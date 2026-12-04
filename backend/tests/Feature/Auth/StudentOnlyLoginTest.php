<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The online examination portal authenticates exclusively against
 * POST /api/v1/login (see artifacts/online-examination/src/lib/endpoints.ts).
 * That endpoint must accept student accounts, refuse privileged roles, and
 * answer CORS preflight requests from the deployed portal origin.
 */
class StudentOnlyLoginTest extends TestCase
{
    use RefreshDatabase;

    private const PORTAL_ORIGIN = 'https://online-examination-system-olive.vercel.app';

    public function test_student_can_log_in(): void
    {
        User::factory()->student()->create(['email' => 'student.login@test.local']);

        $this->postJson('/api/v1/login', [
            'email' => 'student.login@test.local',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role_slug', 'student')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'user']]);
    }

    public function test_admin_cannot_log_in_through_the_portal_endpoint(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin.login@test.local']);

        $this->postJson('/api/v1/login', [
            'email' => 'admin.login@test.local',
            'password' => 'password',
        ])->assertStatus(403);

        // No session token may be issued to a blocked privileged account.
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $admin->id]);
    }

    public function test_cors_preflight_allows_the_portal_origin(): void
    {
        $this->withHeaders([
            'Origin' => self::PORTAL_ORIGIN,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])
            ->options('/api/v1/login')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', self::PORTAL_ORIGIN);
    }

    public function test_cors_preflight_refuses_unknown_origins(): void
    {
        $this->withHeaders([
            'Origin' => 'https://evil.example.com',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])
            ->options('/api/v1/login')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
