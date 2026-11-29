<?php

namespace Tests\Feature;

use App\Models\StudentScore;
use App\Support\StudentId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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

        $response = $this->post('/', ['student_id' => '00007']);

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

    public function test_unknown_id_and_missing_leading_zeros_use_the_same_error(): void
    {
        StudentScore::query()->insert([
            'department' => 'BSIT1', 'written_score' => 50,
        ] + StudentId::storage('BSIT1', '00007'));

        foreach (['99999', '7'] as $id) {
            $this->post('/', ['student_id' => $id])
                ->assertNotFound()
                ->assertSee('No score matched that Student ID.')
                ->assertDontSee('score-value');
        }
    }

    public function test_duplicate_ids_across_classes_do_not_reveal_a_score(): void
    {
        StudentScore::query()->insert([
            ['department' => 'BSIT1', 'written_score' => 50] + StudentId::storage('BSIT1', '00007'),
            ['department' => 'BSAB1', 'written_score' => 19] + StudentId::storage('BSAB1', '00007'),
        ]);

        $this->post('/', ['student_id' => '00007'])->assertNotFound()->assertDontSee('score-value');
    }

    public function test_invalid_input_is_rejected_without_flashing_the_id(): void
    {
        $this->post('/', ['student_id' => 'invalid@id'])
            ->assertUnprocessable()
            ->assertDontSee('invalid@id')
            ->assertSessionMissing('_old_input.student_id');
    }

    public function test_lookup_form_asks_only_for_student_id(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('name="department"', false)
            ->assertSee('name="student_id"', false)
            ->assertDontSee('name="access_code"', false);
    }

    public function test_lookups_are_throttled_and_throttled_responses_are_not_cached(): void
    {
        $this->withCookie(config('session.cookie'), Str::random(40));

        for ($attempt = 0; $attempt < 8; $attempt++) {
            $this->post('/', ['student_id' => '99999'])->assertNotFound();
        }

        $response = $this->post('/', ['student_id' => '99999']);
        $response->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertSee('Too many score lookups. Wait a minute and try again.')
            ->assertSee('name="student_id"', false);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_students_on_the_same_ip_get_separate_lookup_budgets(): void
    {
        StudentScore::query()->insert([
            'department' => 'BSIT1', 'written_score' => 50,
        ] + StudentId::storage('BSIT1', '00007'));

        for ($student = 0; $student < 61; $student++) {
            $this->withCookie(config('session.cookie'), Str::random(40))
                ->post('/', ['student_id' => '00007'])
                ->assertOk();
        }
    }

    public function test_failed_guesses_are_throttled_across_sessions_on_the_same_ip(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->withCookie(config('session.cookie'), Str::random(40))
                ->post('/', ['student_id' => '99999'])
                ->assertNotFound();
        }

        $this->withCookie(config('session.cookie'), Str::random(40))
            ->post('/', ['student_id' => '99999'])
            ->assertTooManyRequests();
    }
}
