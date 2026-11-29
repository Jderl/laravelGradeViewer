<?php

namespace App\Console\Commands;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Throwable;

class DeployScores extends Command
{
    public const SCHEMA = 'scoreviewer_app';

    protected $signature = 'scores:deploy {--snapshot= : Path to an encrypted deployment snapshot}';

    protected $description = 'Prepare the private deployment schema and load an encrypted score snapshot';

    public function handle(): int
    {
        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.search_path') !== self::SCHEMA) {
            $this->error('Set DB_CONNECTION=pgsql and DB_SCHEMA='.self::SCHEMA.' for private deployment.');

            return self::FAILURE;
        }

        try {
            $snapshot = $this->option('snapshot');
            $rows = $snapshot ? $this->readSnapshot($snapshot) : [];
            DB::statement('CREATE SCHEMA IF NOT EXISTS '.self::SCHEMA);

            if ($this->call('migrate', ['--force' => true, '--no-interaction' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            if ($snapshot === null) {
                return self::SUCCESS;
            }

            $inserted = DB::transaction(function () use ($rows): ?int {
                $digest = hash_hmac('sha256', json_encode($rows, JSON_THROW_ON_ERROR), Crypt::getKey());
                if (DB::table('score_deployments')->insertOrIgnore(['digest' => $digest]) === 0) {
                    return null;
                }

                $count = 0;
                foreach (array_chunk($rows, 100) as $batch) {
                    $records = array_map(fn (array $row) => [
                        'department' => $row['department'],
                        'written_score' => $row['written_score'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ] + StudentId::storage($row['department'], $row['student_id']), $batch);
                    $count += DB::table('student_scores')->insertOrIgnore($records);
                }

                return $count;
            });
        } catch (Throwable) {
            $this->error('Deployment import failed. Check the database connection and that the snapshot was exported with this APP_KEY.');

            return self::FAILURE;
        }

        $this->info($inserted === null
            ? 'This score snapshot is already applied.'
            : "Inserted $inserted scores. Existing scores were preserved.");

        return self::SUCCESS;
    }

    private function readSnapshot(string $path): array
    {
        $contents = file_get_contents($path, length: 1_000_001);
        if ($contents === false || strlen($contents) > 1_000_000) {
            throw new \RuntimeException;
        }
        $rows = json_decode(Crypt::decryptString(trim($contents)), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            throw new \RuntimeException;
        }

        $rules = StudentScore::scoreRules();
        $validated = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new \RuntimeException;
            }
            $row = Validator::make($row, $rules)->validate();
            $id = StudentId::normalize($row['student_id']);
            $identity = $row['department'].':'.$id;
            if (isset($validated[$identity])) {
                throw new \RuntimeException;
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
}
