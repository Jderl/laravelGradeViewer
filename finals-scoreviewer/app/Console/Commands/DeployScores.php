<?php

namespace App\Console\Commands;

use App\Support\ScoreSnapshot;
use App\Support\StudentId;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class DeployScores extends Command
{
    public const SCHEMA = 'scoreviewer_app';

    protected $signature = 'scores:deploy {--snapshot= : Path to an encrypted deployment snapshot}';

    protected $description = 'Validate the file-only snapshot or prepare the private PostgreSQL schema';

    public function handle(): int
    {
        $snapshot = $this->option('snapshot');
        if (config('scores.file_only')) {
            try {
                $count = count(ScoreSnapshot::byStudentNumber($snapshot ?? ScoreSnapshot::path()));
            } catch (Throwable) {
                $this->error('Check the encrypted score snapshot, the matching APP_KEY, and that student numbers are unique across classes.');

                return self::FAILURE;
            }

            $this->info("Loaded a read-only snapshot with $count scores.");

            return self::SUCCESS;
        }

        if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.search_path') !== self::SCHEMA) {
            $this->error('Set DB_CONNECTION=pgsql and DB_SCHEMA='.self::SCHEMA.' for private deployment.');

            return self::FAILURE;
        }

        try {
            $rows = $snapshot ? ScoreSnapshot::read($snapshot) : [];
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
}
