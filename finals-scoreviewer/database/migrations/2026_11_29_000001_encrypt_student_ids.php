<?php

use App\Support\StudentId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_INDEX = 'student_scores_department_student_id_unique';

    private const HASH_INDEX = 'student_scores_department_student_id_hash_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('student_scores', 'student_id_ciphertext')) {
            Schema::table('student_scores', function (Blueprint $table): void {
                $table->text('student_id_ciphertext')->nullable();
            });
        }

        if (! Schema::hasColumn('student_scores', 'student_id_hash')) {
            Schema::table('student_scores', function (Blueprint $table): void {
                $table->char('student_id_hash', 64)->nullable();
            });
        }

        if (! Schema::hasColumn('student_scores', 'student_id')) {
            return;
        }

        DB::transaction(function (): void {
            DB::table('student_scores')->select('id', 'department', 'student_id')->chunkById(200, function ($scores): void {
                foreach ($scores as $score) {
                    DB::table('student_scores')->where('id', $score->id)
                        ->update(StudentId::storage($score->department, $score->student_id));
                }
            });
        });

        Schema::table('student_scores', function (Blueprint $table): void {
            $table->text('student_id_ciphertext')->nullable(false)->change();
            $table->char('student_id_hash', 64)->nullable(false)->change();
        });

        if (! Schema::hasIndex('student_scores', self::HASH_INDEX)) {
            Schema::table('student_scores', function (Blueprint $table): void {
                $table->unique(['department', 'student_id_hash'], self::HASH_INDEX);
            });
        }

        if (Schema::hasIndex('student_scores', self::LEGACY_INDEX)) {
            Schema::table('student_scores', function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_INDEX);
            });
        }

        Schema::table('student_scores', function (Blueprint $table): void {
            $table->dropColumn('student_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('student_scores', 'student_id')) {
            Schema::table('student_scores', function (Blueprint $table): void {
                $table->string('student_id', 40)->nullable();
            });
        }

        DB::transaction(function (): void {
            DB::table('student_scores')->select('id', 'student_id_ciphertext')->chunkById(200, function ($scores): void {
                foreach ($scores as $score) {
                    DB::table('student_scores')->where('id', $score->id)
                        ->update(['student_id' => Crypt::decryptString($score->student_id_ciphertext)]);
                }
            });
        });

        Schema::table('student_scores', function (Blueprint $table): void {
            $table->string('student_id', 40)->nullable(false)->change();
            $table->unique(['department', 'student_id'], self::LEGACY_INDEX);
            $table->dropUnique(self::HASH_INDEX);
            $table->dropColumn(['student_id_ciphertext', 'student_id_hash']);
        });
    }
};
