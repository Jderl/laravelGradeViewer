<?php

namespace App\Console\Commands;

use App\Models\StudentScore;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Throwable;

class ExportDeploymentScores extends Command
{
    protected $signature = 'scores:export-deployment';

    protected $description = 'Export local scores to an encrypted Render secret file';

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
            $snapshot = $encrypter->encryptString(json_encode($rows, JSON_THROW_ON_ERROR));
            if ($rows === [] || strlen($snapshot) > 1_000_000) {
                throw new \RuntimeException;
            }
            $path = storage_path('app/private/scoreviewer-scores.enc');
            if (file_put_contents($path, $snapshot, LOCK_EX) !== strlen($snapshot)) {
                throw new \RuntimeException;
            }
        } catch (Throwable) {
            $this->error('Could not export the scores. Check the local database and Render application key.');

            return self::FAILURE;
        }

        $this->info('Exported '.count($rows).' encrypted scores to storage/app/private/scoreviewer-scores.enc.');

        return self::SUCCESS;
    }
}
