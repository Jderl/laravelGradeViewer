<?php

namespace Tests\Feature;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScoreLookupTest extends TestCase
{
    use RefreshDatabase;

    public static function classes(): array
    {
        return [
            ['BSIT1', 'BSIT 1', 50],
            ['BSITAMG3', 'BSIT AMG 3', 43],
            ['BSITWMAD', 'BSIT WMAD', 48],
            ['BSAB1', 'BS Agribusiness 1', 0],
        ];
    }

    #[DataProvider('classes')]
    public function test_it_shows_only_the_matching_score_and_clears_the_result_on_exit(
        string $department,
        string $label,
        int $score,
    ): void {
        StudentScore::query()->insert([
            ['department' => $department, 'written_score' => $score] + StudentId::storage($department, '00007'),
            ['department' => $department, 'written_score' => 19] + StudentId::storage($department, '00008'),
        ]);

        $response = $this->post('/', ['department' => $department, 'student_id' => '00007']);

        $response->assertOk()
            ->assertSee($label)
            ->assertSee("{$score} <span>/ 50</span>", false)
            ->assertSee('Exit')
            ->assertDontSee('19 <span>/ 50</span>', false)
            ->assertDontSee('00007')
            ->assertSessionMissing('score');
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));

        $this->get('/')->assertOk()
            ->assertSee('type="password"', false)
            ->assertDontSee('score-value');
    }

    public function test_wrong_class_unknown_id_and_missing_leading_zeros_use_the_same_error(): void
    {
        StudentScore::query()->insert([
            'department' => 'BSIT1', 'written_score' => 50,
        ] + StudentId::storage('BSIT1', '00007'));

        foreach ([['BSAB1', '00007'], ['BSIT1', '99999'], ['BSIT1', '7']] as [$department, $id]) {
            $this->post('/', ['department' => $department, 'student_id' => $id])
                ->assertNotFound()
                ->assertSee('No score matched those details.')
                ->assertSee('value="'.$department.'" selected', false)
                ->assertDontSee('score-value');
        }
    }

    public function test_invalid_input_is_rejected_without_flashing_the_id(): void
    {
        $this->post('/', ['department' => 'unknown', 'student_id' => 'invalid@id'])
            ->assertUnprocessable()
            ->assertDontSee('invalid@id')
            ->assertSessionMissing('_old_input.student_id');
    }

    public function test_private_deployment_closes_public_score_lookup(): void
    {
        config(['app.public_score_lookup' => false]);

        $this->get('/')->assertOk()->assertSee('Public score lookup is closed.')
            ->assertDontSee('name="student_id"', false);
        $this->post('/', ['department' => 'BSIT1', 'student_id' => '00001'])->assertForbidden();
    }

    public function test_lookups_are_throttled_and_throttled_responses_are_not_cached(): void
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->post('/', ['department' => 'BSIT1', 'student_id' => '99999'])->assertNotFound();
        }

        $response = $this->post('/', ['department' => 'BSIT1', 'student_id' => '99999']);
        $response->assertTooManyRequests();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
