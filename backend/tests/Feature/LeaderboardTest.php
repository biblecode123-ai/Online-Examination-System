<?php

namespace Tests\Feature;

use App\Models\Leaderboard;
use App\Models\QuizEngine\Streak;
use App\Models\QuizLeaderboard;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

/**
 * Legacy leaderboard subsystem tests (MySQL, transactional rollback).
 *
 * Covers the fixes to the existing leaderboard logic:
 *  - recalculateRanks now shares ranks on ties and updates every row
 *  - GET /quiz/leaderboard is scoped to one period + the current window
 *  - GET /leaderboard/{period} only returns rows inside the current window
 *  - LeaderboardResource exposes real streak data (was a hardcoded stub)
 */
class LeaderboardTest extends BaseTestCase
{
    use \Tests\CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function premiumStudent(array $overrides = []): User
    {
        return User::factory()->student()->create(array_merge([
            'is_premium' => true,
            'premium_expires_at' => now()->addDays(30),
        ], $overrides));
    }

    private function regularStudent(): User
    {
        return User::factory()->student()->create(['is_premium' => false]);
    }

    private function quizRow(User $user, string $periodType, $periodStart, $periodEnd, int $points): QuizLeaderboard
    {
        return QuizLeaderboard::create([
            'user_id' => $user->id,
            'period_type' => $periodType,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'total_points' => $points,
            'correct_answers' => $points,
            'incorrect_answers' => 0,
            'quizzes_attempted' => 1,
            'accuracy_rate' => 100,
        ]);
    }

    private function boardRow(User $student, string $type, $periodStart, $periodEnd, float $score): Leaderboard
    {
        return Leaderboard::create([
            'student_id' => $student->id,
            'leaderboard_type' => $type,
            'score' => $score,
            'time_taken' => 60,
            'rank' => 1,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'correct_answers' => 10,
            'total_questions' => 10,
        ]);
    }

    // ------------------------------------------------------------------
    // recalculateRanks — ties share a rank, every row is updated
    // ------------------------------------------------------------------

    public function test_quiz_leaderboard_recalculate_ranks_shares_ties_and_updates_all_rows()
    {
        $start = now()->startOfDay()->toDateString();
        $end = now()->endOfDay()->toDateString();

        $a = $this->premiumStudent();
        $b = $this->premiumStudent();
        $c = $this->premiumStudent();

        $this->quizRow($a, 'daily', $start, $end, 100);
        $this->quizRow($b, 'daily', $start, $end, 100);
        $this->quizRow($c, 'daily', $start, $end, 80);

        QuizLeaderboard::recalculateRanks('daily', $start);

        $ranks = QuizLeaderboard::where('period_type', 'daily')
            ->whereDate('period_start', $start)
            ->orderByDesc('total_points')
            ->pluck('rank')
            ->all();

        // Dense ranking: 100/100 share rank 1, 80 gets rank 2.
        $this->assertSame([1, 1, 2], array_map('intval', $ranks));
    }

    public function test_recalculate_ranks_leaves_no_stale_rows()
    {
        $start = now()->startOfDay()->toDateString();
        $end = now()->endOfDay()->toDateString();

        $u1 = $this->premiumStudent();
        $u2 = $this->premiumStudent();

        // Pre-set a wrong rank that a tie skip would previously leave behind.
        $r1 = $this->quizRow($u1, 'daily', $start, $end, 90);
        $r2 = $this->quizRow($u2, 'daily', $start, $end, 90);
        $r1->update(['rank' => 9]);
        $r2->update(['rank' => 9]);

        QuizLeaderboard::recalculateRanks('daily', $start);

        $this->assertSame(1, (int) $r1->fresh()->rank);
        $this->assertSame(1, (int) $r2->fresh()->rank);
    }

    // ------------------------------------------------------------------
    // GET /quiz/leaderboard — period + window scoping, premium gate
    // ------------------------------------------------------------------

    public function test_quiz_leaderboard_index_scopes_to_period_and_current_window()
    {
        $me = $this->premiumStudent();
        $rival = $this->premiumStudent();

        $today = now()->startOfDay()->toDateString();
        $todayEnd = now()->endOfDay()->toDateString();
        $lastWeek = now()->subDays(7)->startOfDay()->toDateString();
        $lastWeekEnd = now()->subDays(7)->endOfDay()->toDateString();

        // Today's daily rows.
        $this->quizRow($me, 'daily', $today, $todayEnd, 50);
        $this->quizRow($rival, 'daily', $today, $todayEnd, 90);
        // A stale daily row from last week must NOT appear.
        $this->quizRow($rival, 'daily', $lastWeek, $lastWeekEnd, 500);
        // A weekly row must NOT appear on the daily board.
        $this->quizRow($me, 'weekly', now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString(), 300);

        QuizLeaderboard::recalculateRanks('daily', $today);

        $response = $this->actingAs($me, 'sanctum')->getJson('/api/v1/quiz/leaderboard?period=daily');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.period', 'daily');

        $rows = $response->json('data.leaderboard.data');

        $this->assertCount(2, $rows, 'Only today\'s daily rows must be returned.');
        $this->assertEquals(1, $rows[0]['rank'], 'Highest points must rank first.');
        $this->assertEquals($rival->id, $rows[0]['user_id']);
        $this->assertTrue($rows[1]['is_current_user'], 'Requester must be flagged.');

        // user_rank must be scoped to the same period + window.
        $this->assertEquals(2, $response->json('data.user_rank.rank'));
    }

    public function test_quiz_leaderboard_index_rejects_non_premium()
    {
        $user = $this->regularStudent();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/quiz/leaderboard');

        $response->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    // ------------------------------------------------------------------
    // GET /leaderboard/{period} — current-window scoping
    // ------------------------------------------------------------------

    public function test_daily_leaderboard_endpoint_scopes_to_current_window()
    {
        $today = $this->premiumStudent();
        $stale = $this->premiumStudent();

        $this->boardRow($today, 'daily', now()->startOfDay(), now()->endOfDay(), 90.0);
        // Same type but a previous day — must be excluded.
        $this->boardRow($stale, 'daily', now()->subDays(3)->startOfDay(), now()->subDays(3)->endOfDay(), 100.0);

        $response = $this->actingAs($today, 'sanctum')->getJson('/api/v1/leaderboard/daily');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        // resourceCollectionResponse nests the collection directly under `data`
        // (an AnonymousResourceCollection serializes to a flat array of items).
        $rows = $response->json('data');
        $this->assertCount(1, $rows, 'Only today\'s daily rows must be returned.');
        $this->assertEquals($today->id, $rows[0]['student_id']);
    }

    // ------------------------------------------------------------------
    // LeaderboardResource — real streak data
    // ------------------------------------------------------------------

    public function test_leaderboard_resource_exposes_real_streak()
    {
        $student = $this->premiumStudent();

        Streak::create([
            'user_id' => $student->id,
            'current_streak' => 5,
            'longest_streak' => 9,
            'last_active_date' => today()->toDateString(),
        ]);

        $this->boardRow($student, 'daily', now()->startOfDay(), now()->endOfDay(), 90.0);

        $response = $this->actingAs($student, 'sanctum')->getJson('/api/v1/leaderboard/daily');

        $response->assertStatus(200);

        $streakInfo = collect($response->json('data'))->first()['streak_info'];

        $this->assertSame(5, $streakInfo['current_streak']);
        $this->assertSame(9, $streakInfo['best_streak']);
        $this->assertSame('quiz', $streakInfo['streak_type']);
    }
}
