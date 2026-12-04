<?php

namespace Tests\Feature;

use App\Models\StudySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudySessionActiveTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'student']);
    }

    private function authHeaders(): array
    {
        $this->actingAs($this->user, 'sanctum');
        return ['Accept' => 'application/json'];
    }

    /** Start a session creates an active session with correct defaults */
    public function test_start_session_creates_active_session(): void
    {
        $response = $this->postJson('/api/study-sessions/start', [
            'session_type' => 'note_viewed',
            'study_material_id' => null,
        ], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals('active', $response->json('data.status'));
        $this->assertNull($response->json('data.last_activity_at'));
        $this->assertEquals(0, $response->json('data.active_seconds'));
    }

    /** Starting a second session for same user + material resumes existing */
    public function test_start_duplicate_resumes_existing_session(): void
    {
        $this->postJson('/api/study-sessions/start', [
            'session_type' => 'note_viewed',
            'study_material_id' => 42,
        ], $this->authHeaders());

        $response = $this->postJson('/api/study-sessions/start', [
            'session_type' => 'note_viewed',
            'study_material_id' => 42,
        ], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals('active', $response->json('data.status'));

        // Only one active session for this user + material
        $count = StudySession::where('user_id', $this->user->id)
            ->where('study_material_id', 42)
            ->count();
        $this->assertEquals(1, $count);
    }

    /** Heartbeat credits time correctly (capped at 60s) */
    public function test_heartbeat_credits_correct_time(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinute(),
            'last_activity_at' => now()->subSeconds(30),
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/heartbeat", [], $this->authHeaders());

        $response->assertOk();
        $this->assertGreaterThanOrEqual(25, $response->json('data.active_seconds'));
        $this->assertLessThanOrEqual(35, $response->json('data.active_seconds'));
        $this->assertEquals('active', $response->json('data.status'));
    }

    /** Heartbeat caps credit at 60 seconds */
    public function test_heartbeat_caps_at_60_seconds(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinutes(5),
            'last_activity_at' => now()->subMinutes(3), // 180s gap
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/heartbeat", [], $this->authHeaders());

        $response->assertOk();
        // Should be exactly 60 (the cap), not 180
        $this->assertEquals(60, $response->json('data.active_seconds'));
    }

    /** Heartbeat rejects too-close requests (< 15s) */
    public function test_heartbeat_rejects_too_close_requests(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinute(),
            'last_activity_at' => now(), // just now
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/heartbeat", [], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals(0, $response->json('data.active_seconds'));
    }

    /** Heartbeat on terminal session is no-op */
    public function test_heartbeat_on_terminal_session_does_nothing(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'completed',
            'started_at' => now()->subMinutes(5),
            'ended_at' => now(),
            'active_seconds' => 120,
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/heartbeat", [], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals(120, $response->json('data.active_seconds'));
        $this->assertEquals('completed', $response->json('data.status'));
    }

    /** Cannot heartbeat another user's session */
    public function test_cannot_heartbeat_other_user_session(): void
    {
        $otherUser = User::factory()->create(['role' => 'student']);
        $session = StudySession::create([
            'user_id' => $otherUser->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinute(),
            'last_activity_at' => now()->subSeconds(30),
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/heartbeat", [], $this->authHeaders());

        $response->assertForbidden();
    }

    /** End session marks status as completed */
    public function test_end_session_marks_completed(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinutes(5),
            'last_activity_at' => now()->subSeconds(30),
            'active_seconds' => 180,
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/end", [], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals('completed', $response->json('data.status'));
    }

    /** Pause session sets status to paused */
    public function test_pause_session_sets_paused(): void
    {
        $session = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinutes(5),
            'last_activity_at' => now()->subSeconds(30),
            'active_seconds' => 60,
        ]);

        $response = $this->postJson("/api/study-sessions/{$session->id}/pause", [], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals('paused', $response->json('data.status'));
        $this->assertGreaterThanOrEqual(60, $response->json('data.active_seconds'));
    }

    /** Expire stale sessions marks sessions older than 2 minutes as expired */
    public function test_expire_stale_sessions(): void
    {
        $stale = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinutes(5),
            'last_activity_at' => now()->subMinutes(3), // 3 min ago — stale
        ]);

        $fresh = StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'active',
            'started_at' => now()->subMinute(),
            'last_activity_at' => now()->subSeconds(10), // 10s ago — fresh
        ]);

        $response = $this->artisan('study-sessions:expire');

        $stale->refresh();
        $fresh->refresh();
        $this->assertEquals('expired', $stale->status);
        $this->assertEquals('active', $fresh->status);
    }

    /** Study analytics endpoint returns correct structure */
    public function test_study_analytics_returns_structure(): void
    {
        // Create a completed session with study time
        StudySession::create([
            'user_id' => $this->user->id,
            'session_type' => 'note_viewed',
            'status' => 'completed',
            'started_at' => now()->subDays(2),
            'ended_at' => now()->subDays(2)->addMinutes(10),
            'active_seconds' => 600,
            'progress_percent' => 100,
        ]);

        $response = $this->getJson('/api/v1/performance/study-analytics?period=30d', $this->authHeaders());

        $response->assertOk();
        $response->assertJsonStructure([
            'success',
            'data' => [
                'summary' => [
                    'total_active_seconds',
                    'total_active_hours',
                    'total_sessions',
                    'completed_sessions',
                    'notes_started',
                    'avg_session_seconds',
                ],
                'daily',
                'weekly',
                'monthly',
                'courses',
                'recent_activity',
            ],
        ]);

        $this->assertEquals(600, $response->json('data.summary.total_active_seconds'));
        $this->assertEquals(1, $response->json('data.summary.total_sessions'));
    }
}
