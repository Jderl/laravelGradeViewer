<?php

namespace App\Console\Commands;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ImportStudentScores extends Command
{
    protected $signature = 'scores:import {file : Path to the CSV file}';

    protected $description = 'Validate and import written exam scores from a CSV file';

    public function handle(): int
    {
        $file = $this->argument('file');

        if (! is_file($file) || ! is_readable($file) || ($stream = @fopen($file, 'rb')) === false) {
            $this->error('The CSV file could not be opened.');

            return self::FAILURE;
        }

        try {
            $rows = $this->readRows($stream);
        } finally {
            fclose($stream);
        }

        if ($rows === null) {
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($rows): void {
                foreach (array_chunk($rows, 100) as $batch) {
                    StudentScore::query()->upsert($batch, ['department', 'student_id_hash'], ['written_score']);
                }
            });
        } catch (QueryException) {
            $this->error('The database rejected the import. No rows were saved.');

            return self::FAILURE;
        }

        $this->info('Imported '.count($rows).' score(s).');

        return self::SUCCESS;
    }

    private function readRows($stream): ?array
    {
        $columns = ['department', 'student_id', 'written_score'];
        $header = fgetcsv($stream, escape: '');

        if ($header !== false) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0] ?? '');
        }

        if ($header !== $columns) {
            $this->error('The CSV headers must be department,student_id,written_score.');

            return null;
        }

        $rules = StudentScore::scoreRules();
        $rows = [];
        $record = 1;

        while (($values = fgetcsv($stream, escape: '')) !== false) {
            $record++;

            if ($values === [null]) {
                continue;
            }

            if (count($values) !== count($columns)) {
                $this->error("CSV record {$record} must have three fields.");

                return null;
            }

            $row = array_combine($columns, array_map('trim', $values));

            if (Validator::make($row, $rules)->fails()) {
                $this->error("CSV record {$record} contains an invalid class, Student ID, or score.");

                return null;
            }

            $storage = StudentId::storage($row['department'], $row['student_id']);
            $key = $storage['student_id_hash'];

            if (isset($rows[$key])) {
                $this->error("CSV record {$record} duplicates a class and Student ID in this file.");

                return null;
            }

            $rows[$key] = [
                'department' => $row['department'],
                'written_score' => (int) $row['written_score'],
            ] + $storage;
        }

        if (! feof($stream) || $rows === []) {
            $this->error('The CSV must contain at least one readable score row.');

            return null;
        }

        return array_values($rows);
    }
}
