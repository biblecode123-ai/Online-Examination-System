<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quiz listing contract (`GET /api/v1/quizzes` and `/quizzes/public`).
 *
 * Pins:
 *   1. the list is scoped to the quiz exam category (slug 'quiz');
 *   2. guests get the public list (no auth), with my_attempt absent/null;
 *   3. the paginator envelope survives (page/per_page/total/last_page);
 *   4. the listing payload NEVER carries answer keys (is_correct /
 *      explanation) even for premium/other-audience quizzes;
 *   5. duration_seconds + server_time ride along for the client's
 *      server-anchored availability countdown.
 */
class QuizListingContractTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        } catch (\BadMethodCallException) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
        Cache::flush();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    private function roleId(string $slug): int
    {
        return (int) DB::table('roles')->where('slug', $slug)->value('id');
    }

    private function student(): User
    {
        return User::factory()->create(['role_id' => $this->roleId('student')]);
    }

    /**
     * A quiz-category exam with one MCQ whose options carry is_correct, and
     * whose question carries an explanation — so the leakage assertions are
     * meaningful.
     */
    private function quizExam(array $overrides = []): int
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Quiz', 'slug' => 'quiz',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $examId = (int) DB::table('exams')->insertGetId(array_merge([
            'exam_title' => 'Listing Quiz ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 10,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));

        $qId = (int) DB::table('questions')->insertGetId([
            'question_text' => 'Listing Q?',
            'question_type' => 'multiple_choice',
            'explanation' => 'SECRET_EXPLANATION',
            'answer' => 'A',
            'points' => 2,
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['A', 'B'] as $label) {
            DB::table('question_options')->insertGetId([
                'question_id' => $qId,
                'option_label' => strtolower($label),
                'option_text' => $label === 'A' ? '4' : '5',
                'is_correct' => $label === 'A' ? 1 : 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('exam_questions')->insert([
            'exam_id' => $examId, 'question_id' => $qId,
            'order_number' => 1, 'points' => 2,
        ]);

        return $examId;
    }

    /** A non-quiz exam that must NEVER appear in the quiz listing. */
    private function academicExam(): int
    {
        $creator = User::factory()->create(['role_id' => $this->roleId('admin')]);
        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Grade 6', 'slug' => 'grade-6-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Academic Exam ' . uniqid(),
            'category_id' => $catId,
            'total_time' => 60,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $creator->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* ── listing scope + envelope ────────────────────────────── */

    public function test_guest_gets_public_quiz_list_without_authentication(): void
    {
        $this->quizExam();
        $this->academicExam(); // must be excluded

        $res = $this->getJson('/api/v1/quizzes/public');

        $res->assertStatus(200);
        $body = $res->json();
        $this->assertArrayHasKey('server_time', $body);
        $items = $body['data']['data'] ?? $body['data'];
        $this->assertCount(1, $items);
        // Guests get no attempt data — the key is null, never a payload.
        $this->assertNull($items[0]['my_attempt'] ?? null);
    }

    public function test_signed_in_list_is_scoped_to_quiz_category_and_paginated(): void
    {
        $quizId = $this->quizExam();
        $academicId = $this->academicExam();

        $res = $this->actingAs($this->student(), 'sanctum')
            ->getJson('/api/v1/quizzes');

        $res->assertStatus(200);
        $body = $res->json();
        $this->assertArrayHasKey('server_time', $body);

        $items = $body['data']['data'];
        $ids = array_map(fn ($i) => (int) $i['id'], $items);
        $this->assertContains($quizId, $ids);
        $this->assertNotContains($academicId, $ids);

        // Paginator envelope survived the controller transform.
        foreach (['current_page', 'last_page', 'per_page', 'total'] as $key) {
            $this->assertArrayHasKey($key, $body['data']);
        }
        $this->assertSame(1, $body['data']['total']);
    }

    public function test_listing_payload_never_exposes_answer_keys(): void
    {
        $this->quizExam();

        $res = $this->actingAs($this->student(), 'sanctum')
            ->getJson('/api/v1/quizzes');

        $res->assertStatus(200);
        $raw = $res->getContent();

        // The listing is metadata-only: no questions, no options, no key.
        $this->assertStringNotContainsString('SECRET_EXPLANATION', $raw);
        $this->assertStringNotContainsString('is_correct', $raw);
        $this->assertStringNotContainsString('questionOptions', $raw);
    }

    public function test_listing_exposes_duration_seconds_and_window_fields(): void
    {
        $examId = $this->quizExam();

        DB::table('exams')->where('id', $examId)->update([
            'active_from' => now()->subHour(),
            'active_until' => now()->addDay(),
        ]);

        $res = $this->actingAs($this->student(), 'sanctum')
            ->getJson('/api/v1/quizzes');

        $res->assertStatus(200);
        $items = $res->json('data.data');
        $item = collect($items)->firstWhere('id', $examId);

        $this->assertNotNull($item);
        $this->assertArrayHasKey('duration_seconds', $item);
        $this->assertSame(600, (int) $item['duration_seconds']); // 10 min
        $this->assertSame('active', $item['availability']);
        $this->assertNotNull($item['active_until']);
    }

    /* ── student league leave (the new endpoint) ─────────────── */

    public function test_student_can_leave_a_league_they_joined(): void
    {
        $student = $this->student();
        $leagueId = (int) League::create([
            'name' => 'Bronze ' . uniqid(),
            'slug' => 'bronze-' . uniqid(),
            'tier_order' => 1,
            'min_xp' => 0,
            'is_active' => true,
        ])->id;
        LeagueMembership::create([
            'user_id' => $student->id,
            'league_id' => $leagueId,
            'is_active' => true,
            'joined_at' => now(),
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/leagues/{$leagueId}/leave")
            ->assertStatus(200);

        $this->assertFalse(
            (bool) LeagueMembership::where('user_id', $student->id)->where('league_id', $leagueId)->value('is_active')
        );
    }

    public function test_leave_rejects_non_members(): void
    {
        $student = $this->student();
        $leagueId = (int) League::create([
            'name' => 'Silver ' . uniqid(),
            'slug' => 'silver-' . uniqid(),
            'tier_order' => 2,
            'min_xp' => 100,
            'is_active' => true,
        ])->id;

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/v1/leagues/{$leagueId}/leave")
            ->assertStatus(422);
    }

    public function test_leave_requires_authentication(): void
    {
        $leagueId = (int) League::create([
            'name' => 'Gold ' . uniqid(),
            'slug' => 'gold-' . uniqid(),
            'tier_order' => 3,
            'min_xp' => 500,
            'is_active' => true,
        ])->id;

        $this->postJson("/api/v1/leagues/{$leagueId}/leave")
            ->assertStatus(401);
    }

    /* ── public detail endpoint (guest-safe) ─────────────────── */

    public function test_guest_can_view_public_quiz_detail_without_answers(): void
    {
        $examId = $this->quizExam();

        $res = $this->getJson("/api/v1/quizzes/public/{$examId}");

        $res->assertStatus(200);
        $body = $res->json();
        $this->assertArrayHasKey('server_time', $body);
        $this->assertNull($body['data']['my_attempt'] ?? null);
        $raw = $res->getContent();
        $this->assertStringNotContainsString('SECRET_EXPLANATION', $raw);
        $this->assertStringNotContainsString('is_correct', $raw);
    }

    public function test_detail_rejects_non_quiz_exams(): void
    {
        $academicId = $this->academicExam();

        $this->getJson("/api/v1/quizzes/public/{$academicId}")
            ->assertStatus(422);
    }
}
