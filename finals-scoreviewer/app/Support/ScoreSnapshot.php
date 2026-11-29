<?php

namespace App\Support;

use App\Models\StudentScore;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

final class ScoreSnapshot
{
    private const CSV_COLUMNS = ['department', 'student_id', 'written_score'];

    public static function path(): string
    {
        return storage_path('app/private/scoreviewer-scores.enc');
    }

    public static function read(string $path): array
    {
        $contents = is_readable($path) ? file_get_contents($path, length: 1_000_001) : false;
        if ($contents === false || strlen($contents) > 1_000_000) {
            throw new RuntimeException('The encrypted score snapshot is missing or too large.');
        }

        $data = Crypt::decryptString(trim($contents));
        $rows = str_starts_with(ltrim($data), '[')
            ? json_decode($data, true, flags: JSON_THROW_ON_ERROR)
            : self::readCsv($data);
        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            throw new RuntimeException('The score snapshot must contain a list of scores.');
        }

        $rules = StudentScore::scoreRules();
        $validated = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('The score snapshot contains an invalid row.');
            }
            $row = Validator::make($row, $rules)->validate();
            $id = StudentId::normalize($row['student_id']);
            $identity = $row['department'].':'.$id;
            if (isset($validated[$identity])) {
                throw new RuntimeException('The score snapshot contains a duplicate score.');
            }
            $validated[$identity] = [
                'department' => $row['department'],
                'student_id' => $id,
                'written_score' => (int) $row['written_score'],
            ];
        }
        ksort($validated);

        return array_values($validated);
    }

    public static function encodeCsv(array $rows): string
    {
        $stream = self::openCsvStream();
        try {
            fputcsv($stream, self::CSV_COLUMNS, escape: '');
            foreach ($rows as $row) {
                fputcsv($stream, [$row['department'], $row['student_id'], $row['written_score']], escape: '');
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Could not generate the score CSV.');
            }

            return $csv;
        } finally {
            fclose($stream);
        }
    }

    private static function readCsv(string $csv): array
    {
        $stream = self::openCsvStream();
        try {
            fwrite($stream, $csv);
            rewind($stream);
            if (fgetcsv($stream, escape: '') !== self::CSV_COLUMNS) {
                throw new RuntimeException('The score CSV header is invalid.');
            }

            $rows = [];
            while (($fields = fgetcsv($stream, escape: '')) !== false) {
                if (count($fields) !== count(self::CSV_COLUMNS)) {
                    throw new RuntimeException('The score CSV contains an invalid row.');
                }
                $rows[] = array_combine(self::CSV_COLUMNS, $fields);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    private static function openCsvStream()
    {
        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Could not open the score CSV stream.');
        }

        return $stream;
    }

    public static function byStudentNumber(string $path): array
    {
        $scores = [];
        foreach (self::read($path) as $row) {
            $id = $row['student_id'];
            if (isset($scores[$id])) {
                throw new RuntimeException('Student numbers must be unique across classes in file-only mode.');
            }
            $scores[$id] = [
                'department' => $row['department'],
                'written_score' => $row['written_score'],
            ];
        }

        return $scores;
    }
}
