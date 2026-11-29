<?php

namespace Tests\Feature;

use App\Models\StudentScore;
use App\Models\User;
use App\Support\StudentAccessCode;
use App\Support\StudentId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminScoresTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_areas_require_an_administrator(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/scores')->assertRedirect('/admin/login');
        $this->post('/admin/scores/access')->assertRedirect('/admin/login');

        $user = User::factory()->create();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($user)->get('/admin')->assertForbidden();
        $this->post('/admin/scores')->assertForbidden();
        $this->post('/admin/scores/access')->assertForbidden();
    }

    public function test_secure_account_creation_sign_in_and_sign_out(): void
    {
        $password = 'a-long-local-test-password';
        $this->artisan('admin:create', ['email' => 'scores@example.test'])
            ->expectsQuestion('Password (14–72 bytes)', $password)
            ->expectsQuestion('Confirm password', $password)
            ->assertSuccessful();

        $user = User::query()->where('email', 'scores@example.test')->firstOrFail();
        $this->assertTrue($user->is_admin);
        $this->assertTrue(Hash::check($password, $user->password));
        $this->assertNotSame($password, $user->password);

        $this->post('/admin/login', ['email' => $user->email, 'password' => $password])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $dashboard = $this->get('/admin')->assertOk()->assertSee('All departments')->assertSee('BSIT WMAD');
        $this->assertTrue($dashboard->headers->hasCacheControlDirective('no-store'));
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_admin_can_create_search_update_move_and_delete_an_encrypted_score(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $scoreData = ['department' => 'BSITWMAD', 'student_id' => '00023-ab', 'written_score' => 48];
        $this->post('/admin/scores', $scoreData)->assertRedirect('/admin');

        $score = StudentScore::query()->sole();
        $this->assertFalse(Schema::hasColumn('student_scores', 'student_id'));
        $this->assertStringNotContainsString('00023-AB', $score->student_id_ciphertext);
        $this->assertSame('00023-AB', $score->studentId());
        $this->assertSame(StudentId::fingerprint('BSITWMAD', '00023-ab'), $score->student_id_hash);

        $this->get('/admin?department=BSITWMAD')->assertOk()->assertSee('••••3-AB')->assertDontSee('00023-AB');
        $this->get('/admin?department=BSIT1')->assertOk()->assertSee('No matching scores.');
        $this->post('/admin/scores/search', ['student_id' => '00023-ab'])
            ->assertOk()->assertSee('••••3-AB')->assertDontSee('00023-AB');

        $this->from('/admin/scores/create')->post('/admin/scores', $scoreData)
            ->assertRedirect('/admin/scores/create')
            ->assertSessionHasErrors('student_id')
            ->assertSessionMissing('_old_input.student_id');
        $this->assertDatabaseCount('student_scores', 1);

        $this->put("/admin/scores/{$score->id}", ['department' => 'BSIT1', 'written_score' => 35])
            ->assertRedirect('/admin');

        $this->post('/', ['department' => 'BSITWMAD', 'student_id' => '00023-ab'])->assertNotFound();
        $this->post('/', ['department' => 'BSIT1', 'student_id' => '00023-AB'])->assertOk()
            ->assertSee('35 <span>/ 50</span>', false);
        $this->delete("/admin/scores/{$score->id}")->assertRedirect('/admin');
        $this->assertDatabaseEmpty('student_scores');
    }

    public function test_admin_sign_in_is_rate_limited_separately_from_lookups(): void
    {
        $credentials = ['email' => 'invalid@example.test', 'password' => 'incorrect-password'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/admin/login', $credentials)->assertSessionHasErrors('email');
        }
        $this->post('/admin/login', $credentials)->assertTooManyRequests();
        $this->post('/', ['department' => 'BSIT1', 'student_id' => '00001'])->assertNotFound();
    }

    public function test_admin_issues_missing_codes_and_can_rotate_one_without_exposing_the_old_code(): void
    {
        config(['app.student_access_code_required' => true]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $details = ['department' => 'BSIT1', 'student_id' => '00007'];
        $this->post('/admin/scores', $details + ['written_score' => 48])->assertRedirect('/admin');
        $score = StudentScore::query()->sole();

        $download = $this->post('/admin/scores/access', ['department' => 'BSIT1'])
            ->assertOk()->assertDownload('student-access-BSIT1.csv');
        $csv = explode("\n", trim($download->streamedContent()));
        $this->assertSame('department,student_id,access_code', $csv[0]);
        [$department, $studentId, $accessCode] = str_getcsv($csv[1], escape: '');
        $this->assertSame(['BSIT1', '00007'], [$department, $studentId]);
        $this->assertTrue($download->headers->hasCacheControlDirective('no-store'));
        $this->assertSame(StudentAccessCode::hash($accessCode), $score->fresh()->student_access_hash);
        $this->post('/admin/scores/access', ['department' => 'BSIT1'])->assertRedirect('/admin?department=BSIT1');
        $this->post('/', $details + ['access_code' => $accessCode])->assertOk();

        $rotated = $this->post("/admin/scores/{$score->id}/access")->assertDownload('student-access-code.csv');
        $newRow = explode("\n", trim($rotated->streamedContent()))[1];
        $replacement = str_getcsv($newRow, escape: '')[2];
        $this->assertNotSame($accessCode, $replacement);
        $this->post('/', $details + ['access_code' => $accessCode])->assertNotFound();
        $this->post('/', $details + ['access_code' => $replacement])->assertOk();

        $this->put("/admin/scores/{$score->id}", ['department' => 'BSIT1', 'student_id' => '00008', 'written_score' => 48])
            ->assertRedirect('/admin');
        $this->assertNull($score->fresh()->student_access_hash);
    }
}
