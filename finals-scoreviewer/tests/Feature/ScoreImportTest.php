<?php

namespace Tests\Feature;

use App\Support\StudentId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScoreImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_import_then_upsert_preserves_one_row_per_class_and_id(): void
    {
        $this->artisan('scores:import', ['file' => database_path('sample-scores.csv')])->assertSuccessful();
        $this->assertDatabaseCount('student_scores', 3);

        $this->importCsv("BSIT1,00001,49\nBSAB1,00001,0\nBSITWMAD,00001,48\n", 0);

        $this->assertDatabaseCount('student_scores', 5);
        $this->assertDatabaseHas('student_scores', [
            'department' => 'BSIT1', 'student_id_hash' => StudentId::fingerprint('BSIT1', '00001'), 'written_score' => 49,
        ]);
        $this->assertDatabaseHas('student_scores', [
            'department' => 'BSAB1', 'student_id_hash' => StudentId::fingerprint('BSAB1', '00001'), 'written_score' => 0,
        ]);
        $this->assertDatabaseHas('student_scores', [
            'department' => 'BSITWMAD', 'student_id_hash' => StudentId::fingerprint('BSITWMAD', '00001'), 'written_score' => 48,
        ]);
    }

    public function test_entire_import_is_rejected_for_invalid_scores_or_duplicate_rows(): void
    {
        $this->importCsv("BSIT1,00004,45\nBSITAMG3,00005,51\n", 1);
        $this->assertDatabaseEmpty('student_scores');

        $this->importCsv("BSIT1,00004,45\nBSIT1,00004,46\n", 1);
        $this->assertDatabaseEmpty('student_scores');
    }

    private function importCsv(string $rows, int $exitCode): void
    {
        $file = tempnam(sys_get_temp_dir(), 'scoreviewer-test-');

        try {
            file_put_contents($file, "department,student_id,written_score\n".$rows);
            $this->artisan('scores:import', ['file' => $file])->assertExitCode($exitCode);
        } finally {
            unlink($file);
        }
    }
}
