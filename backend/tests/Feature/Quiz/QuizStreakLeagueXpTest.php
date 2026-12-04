<?php

namespace Tests\Feature\Quiz;

use App\Models\Exam;
use App\Models\League;
use App\Models\Streak;
use App\Models\StreakMilestone;
use App\Models\User;
use App\Models\XpAward;

class QuizStreakLeagueXpTest extends QuizTestCase
{
    private function completeQuiz(Exam $quiz, User $user, array $questions): void
    {
        $attemptId = $this->asUser($user)->startQuiz($quiz);
        $this->postJson("/api/v1/quizzes/attempts/{$attemptId}/submit", [
            'answers' => $this->answersFor($questions),
        ])->assertOk();
    }

    public function test_participation_builds_daily_streak(): void
    {
        $category = $this->quizCategory();
        $quiz1 = $this->makeQuiz($category, ['exam_title' => 'Quiz 1']);
        $q1 = $this->addQuestion($quiz1, 10);
        $quiz2 = $this->makeQuiz($category, ['exam_title' => 'Quiz 2']);
        $q2 = $this->addQuestion($quiz2, 10);
        $user = $this->makeStudent();

        $this->completeQuiz($quiz1, $user, [$q1]);

        $this->assertDatabaseHas('streaks', ['user_id' => $user->id, 'current_streak' => 1]);

        // Last participation was yesterday → the next quiz extends the streak.
        Streak::where('user_id', $user->id)->update(['last_active_date' => now()->subDay()->toDateString()]);

        $this->completeQuiz($quiz2, $user, [$q2]);

        $this->assertDatabaseHas('streaks', [
            'user_id' => $user->id,
            'current_streak' => 2,
            'longest_streak' => 2,
        ]);
    }

    public function test_streak_resets_after_missed_day(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q = $this->addQuestion($quiz, 10);
        $user = $this->makeStudent();

        $this->completeQuiz($quiz, $user, [$q]);

        // Last participation was three days ago → the streak restarts.
        Streak::where('user_id', $user->id)->update([
            'current_streak' => 5,
            'longest_streak' => 5,
            'last_active_date' => now()->subDays(3)->toDateString(),
        ]);

        $quiz2 = $this->makeQuiz($category, ['exam_title' => 'Quiz 2']);
        $q2 = $this->addQuestion($quiz2, 10);
        $this->completeQuiz($quiz2, $user, [$q2]);

        $this->assertDatabaseHas('streaks', [
            'user_id' => $user->id,
            'current_streak' => 1,
            'longest_streak' => 5,
        ]);
    }

    public function test_streak_milestone_awarded_once_per_cycle(): void
    {
        StreakMilestone::create([
            'required_days' => 2,
            'reward_xp' => 50,
            'name' => '2 Day Streak',
            'is_active' => true,
        ]);

        $category = $this->quizCategory();
        $quiz1 = $this->makeQuiz($category, ['exam_title' => 'Quiz 1']);
        $q1 = $this->addQuestion($quiz1, 10);
        $quiz2 = $this->makeQuiz($category, ['exam_title' => 'Quiz 2']);
        $q2 = $this->addQuestion($quiz2, 10);
        $user = $this->makeStudent();

        $this->completeQuiz($quiz1, $user, [$q1]);
        Streak::where('user_id', $user->id)->update(['last_active_date' => now()->subDay()->toDateString()]);
        $this->completeQuiz($quiz2, $user, [$q2]);

        $this->assertDatabaseHas('xp_awards', [
            'user_id' => $user->id,
            'source_type' => XpAward::SOURCE_STREAK_MILESTONE,
            'xp_amount' => 50,
        ]);

        // Third quiz the same day: the streak stays at 2 and the milestone
        // must NOT be re-awarded.
        $quiz3 = $this->makeQuiz($category, ['exam_title' => 'Quiz 3']);
        $q3 = $this->addQuestion($quiz3, 10);
        $this->completeQuiz($quiz3, $user, [$q3]);

        $this->assertDatabaseCount('xp_awards', 4); // 3 correct answers + 1 milestone
        $this->assertEquals(
            1,
            XpAward::where('user_id', $user->id)->where('source_type', XpAward::SOURCE_STREAK_MILESTONE)->count()
        );
    }

    public function test_league_points_only_for_members_and_own_leaderboard(): void
    {
        $category = $this->quizCategory();
        $league = League::create(['name' => 'Science League', 'slug' => 'science', 'is_active' => true]);
        $quiz = $this->makeQuiz($category, ['league_id' => $league->id]);
        $q = $this->addQuestion($quiz, 15);
        $user = $this->makeStudent();

        // Not a member yet → the quiz awards XP but no league points and no
        // leaderboard row.
        $this->completeQuiz($quiz, $user, [$q]);
        $this->assertDatabaseMissing('league_leaderboards', ['league_id' => $league->id, 'user_id' => $user->id]);
        $this->assertDatabaseMissing('xp_awards', ['user_id' => $user->id, 'league_id' => $league->id]);

        // Join the league, then a fresh quiz → league points land on the
        // league's own leaderboard.
        $this->postJson("/api/v1/leagues/{$league->id}/join")->assertOk();

        $quiz2 = $this->makeQuiz($category, ['exam_title' => 'Quiz 2', 'league_id' => $league->id]);
        $q2 = $this->addQuestion($quiz2, 15);
        $this->completeQuiz($quiz2, $user, [$q2]);

        $this->assertDatabaseHas('league_leaderboards', [
            'league_id' => $league->id,
            'user_id' => $user->id,
            'period_type' => 'all_time',
            'total_xp' => 15,
        ]);
        $this->assertDatabaseHas('league_memberships', [
            'user_id' => $user->id,
            'league_id' => $league->id,
            'total_xp_earned' => 15,
            'quizzes_completed' => 1,
        ]);
        $this->assertDatabaseHas('xp_awards', ['user_id' => $user->id, 'league_id' => $league->id]);
    }

    public function test_each_league_keeps_its_own_leaderboard(): void
    {
        $category = $this->quizCategory();
        $science = League::create(['name' => 'Science League', 'slug' => 'science', 'is_active' => true]);
        $accounting = League::create(['name' => 'Accounting League', 'slug' => 'accounting', 'is_active' => true]);

        $userA = $this->makeStudent();
        $userB = $this->makeStudent();

        $this->asUser($userA)->postJson("/api/v1/leagues/{$science->id}/join")->assertOk();
        $this->asUser($userB)->postJson("/api/v1/leagues/{$accounting->id}/join")->assertOk();

        $scienceQuiz = $this->makeQuiz($category, ['exam_title' => 'Science Quiz', 'league_id' => $science->id]);
        $qScience = $this->addQuestion($scienceQuiz, 20);
        $this->completeQuiz($scienceQuiz, $userA, [$qScience]);

        $accountingQuiz = $this->makeQuiz($category, ['exam_title' => 'Accounting Quiz', 'league_id' => $accounting->id]);
        $qAccounting = $this->addQuestion($accountingQuiz, 30);
        $this->completeQuiz($accountingQuiz, $userB, [$qAccounting]);

        // Science board: only A. Accounting board: only B.
        $this->assertDatabaseHas('league_leaderboards', ['league_id' => $science->id, 'user_id' => $userA->id, 'period_type' => 'all_time', 'total_xp' => 20]);
        $this->assertDatabaseMissing('league_leaderboards', ['league_id' => $science->id, 'user_id' => $userB->id]);
        $this->assertDatabaseHas('league_leaderboards', ['league_id' => $accounting->id, 'user_id' => $userB->id, 'period_type' => 'all_time', 'total_xp' => 30]);
        $this->assertDatabaseMissing('league_leaderboards', ['league_id' => $accounting->id, 'user_id' => $userA->id]);

        // Ranks were recalculated on the correct boards. The leaderboard API
        // nests the user: {user: {id, name}, total_xp, ...}.
        $this->getJson("/api/v1/leagues/{$science->id}/leaderboard?period=all_time")
            ->assertOk()
            ->assertJsonFragment(['user' => ['id' => $userA->id, 'name' => $userA->name], 'total_xp' => 20]);
    }

    public function test_general_xp_leaderboard_and_rank(): void
    {
        $category = $this->quizCategory();
        $quiz = $this->makeQuiz($category);
        $q = $this->addQuestion($quiz, 25);
        $user = $this->makeStudent();

        $this->completeQuiz($quiz, $user, [$q]);

        $this->getJson('/api/v1/quizzes/leaderboard/xp?period=all_time')
            ->assertOk()
            ->assertJsonFragment(['user_id' => $user->id, 'total_xp' => 25]);

        $this->getJson('/api/v1/quizzes/my/xp-rank')
            ->assertOk()
            ->assertJsonPath('data.total_xp', 25)
            ->assertJsonPath('data.rank_all_time', 1);
    }
}
