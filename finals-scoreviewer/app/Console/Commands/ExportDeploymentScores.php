<?php

namespace App\Console\Commands;

use App\Models\StudentScore;
use App\Support\ScoreSnapshot;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Throwable;

class ExportDeploymentScores extends Command
{
    protected $signature = 'scores:export-deployment {--csv : Also save a private plaintext CSV locally}';

    protected $description = 'Export local scores as an encrypted CSV for Render';

    public function handle(): int
    {
        if (! app()->environment('local') || ! in_array(config('database.default'), ['mysql', 'mariadb'], true)) {
            $this->error('Run the export using the local MariaDB environment.');

            return self::FAILURE;
        }

        try {
            $production = Dotenv::parse(file_get_contents(base_path('.env.production')));
            $key = $production['APP_KEY'] ?? '';
            if (! str_starts_with($key, 'base64:') || ($rawKey = base64_decode(substr($key, 7), true)) === false) {
                throw new \RuntimeException;
            }
            $encrypter = new Encrypter($rawKey, 'AES-256-CBC');
            $rows = [];
            foreach (StudentScore::query()->orderBy('id')->cursor() as $score) {
                $rows[] = [
                    'department' => $score->department,
                    'student_id' => $score->studentId(),
                    'written_score' => $score->written_score,
                ];
            }
            $csv = ScoreSnapshot::encodeCsv($rows);
            $snapshot = $encrypter->encryptString($csv);
            if ($rows === [] || strlen($snapshot) > 1_000_000) {
                throw new \RuntimeException;
            }
            if (file_put_contents(ScoreSnapshot::path(), $snapshot, LOCK_EX) !== strlen($snapshot)) {
                throw new \RuntimeException;
            }

            if ($this->option('csv')) {
                $path = storage_path('app/private/scoreviewer-scores.csv');
                if (file_put_contents($path, $csv, LOCK_EX) !== strlen($csv)) {
                    throw new \RuntimeException;
                }
                $this->info('Saved a private CSV to storage/app/private/scoreviewer-scores.csv.');
            }
        } catch (Throwable) {
            $this->error('Could not export the scores. Check the local database and Render application key.');

            return self::FAILURE;
        }

        $this->info('Exported '.count($rows).' encrypted scores to storage/app/private/scoreviewer-scores.enc.');

        return self::SUCCESS;
    }
}
