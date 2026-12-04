<?php

namespace App\Http\Controllers\Api\V1\Quiz;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\League;
use App\Models\LeagueMembership;
use App\Models\Streak;
use App\Models\StreakMilestone;
use App\Services\EntitlementService;
use App\Services\Quiz\QuizService;
use Illuminate\Http\Request;

/**
 * Student-facing Quiz API.
 *
 * Quiz is an Exam Category ('quiz'); the controller adds the quiz-specific
 * availability/league/XP surface on top of the existing exam system. Every
 * correctness/scoring decision lives server-side in QuizService.
 */
class QuizController extends BaseController
{
    public function __construct(private QuizService $quiz)
    {
    }

    /**
     * List quiz-category exams visible to the user, with availability status
     * and the user's attempt state. Supports ?status=upcoming|active|expired.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $status = $request->query('status');

        $query = Exam::with('category', 'league')
            ->withCount('questions')
            ->whereHas('category', fn ($q) => $q->where('slug', ExamCategory::QUIZ_SLUG))
            ->where('is_active', true);

        EntitlementService::applyAudienceFilter($query, $user);

        $quizzes = $query->orderByDesc('active_from')->paginate((int) $request->get('per_page', 20));

        $quizzes->getCollection()->transform(function (Exam $exam) use ($user) {
            $availability = $this->quiz->availabilityStatus($exam);
            $myAttempt = $user ? $exam->getUserAttempt($user->id) : null;

            return [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'description' => $exam->description,
                'total_time' => (int) $exam->total_time,
                // Authoritative duration in seconds — total_time's unit varies
                // by category (legacy quiz categories store SECONDS), so only
                // the server can convert reliably.
                'duration_seconds' => $exam->getDurationSeconds(),
                'questions_count' => (int) $exam->questions_count,
                'active_from' => $exam->active_from,
                'active_until' => $exam->active_until,
                'availability' => $availability,
                'league' => $exam->league ? ['id' => $exam->league->id, 'name' => $exam->league->name] : null,
                'is_member' => $exam->league_id && $user
                    ? LeagueMembership::where('user_id', $user->id)
                        ->where('league_id', $exam->league_id)
                        ->where('is_active', true)
                        ->exists()
                    : false,
                'my_attempt' => $myAttempt ? [
                    'id' => $myAttempt->id,
                    'status' => $myAttempt->status,
                    'score' => $myAttempt->score,
                ] : null,
            ];
        });

        // Server clock snapshot for availability countdowns — the client must
        // never diff a server timestamp against the device clock.
        return response()->json([
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'data' => $quizzes,
        ]);
    }

    /** Quiz details including availability and the user's attempt state. */
    public function show(Request $request, $id)
    {
        $exam = Exam::with('category', 'league')->withCount('questions')->findOrFail($id);

        if (! $exam->isQuiz()) {
            return response()->json(['success' => false, 'message' => 'Not a Quiz.'], 422);
        }

        $user = $request->user();
        $myAttempt = $user ? $exam->getUserAttempt($user->id) : null;

        return response()->json([
            'success' => true,
            'server_time' => now()->toIso8601String(),
            'data' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'description' => $exam->description,
                'total_time' => (int) $exam->total_time,
                'duration_seconds' => $exam->getDurationSeconds(),
                'questions_count' => (int) $exam->questions_count,
                'active_from' => $exam->active_from,
                'active_until' => $exam->active_until,
                'availability' => $this->quiz->availabilityStatus($exam),
                'league' => $exam->league ? ['id' => $exam->league->id, 'name' => $exam->league->name] : null,
                'is_member' => $exam->league_id && $user
                    ? LeagueMembership::where('user_id', $user->id)
                        ->where('league_id', $exam->league_id)
                        ->where('is_active', true)
                        ->exists()
                    : false,
                'my_attempt' => $myAttempt ? [
                    'id' => $myAttempt->id,
                    'status' => $myAttempt->status,
                    'score' => $myAttempt->score,
                ] : null,
            ],
        ]);
    }

    /**
     * Start (or resume) a quiz. Server validates the availability window,
     * entitlement and attempt rules before creating the attempt.
     */
    public function start(Request $request, $id)
    {
        $exam = Exam::with('category')->findOrFail($id);

        $result = $this->quiz->start($request->user(), $exam);

        if (! $result['ok']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Cannot start this Quiz.',
                'error_code' => $result['code'] ?? null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'resumed' => $result['resumed'],
            'attempt' => $this->attemptPayload($result['attempt']),
            'questions' => $this->quiz->questionsPayload($exam),
        ]);
    }

    /** Resume a started attempt with the safe question payload. */
    public function attempt(Request $request, $attemptId)
    {
        $attempt = ExamAttempt::with('exam.category')->findOrFail($attemptId);

        if ($attempt->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        if (! in_array($attempt->status, ['started', 'in_progress'])) {
            return response()->json(['success' => false, 'message' => 'This attempt is not in progress.'], 422);
        }

        // Server-side enforcement: if the window has elapsed, finalize now.
        if ($attempt->hasTimeExpired()) {
            $result = $this->quiz->finalize($attempt, [], auto: true);

            return response()->json(['success' => true, 'data' => $result]);
        }

        return response()->json([
            'success' => true,
            'attempt' => $this->attemptPayload($attempt),
            'questions' => $this->quiz->questionsPayload($attempt->exam),
        ]);
    }

    /**
     * Submit answers (manual) or finalize an expired attempt. Manual and
     * automatic submission share the same QuizService::finalize pipeline.
     */
    public function submit(Request $request, $attemptId)
    {
        $request->validate([
            'answers' => 'nullable|array',
            'answers.*.question_id' => 'required|integer',
            'answers.*.selected_option_id' => 'nullable|integer',
            'answers.*.answer_text' => 'nullable|string',
        ]);

        $attempt = ExamAttempt::with('exam')->findOrFail($attemptId);

        if ($attempt->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        // Only active or already-completed attempts can be submitted. An
        // abandoned (or legacy-expired) attempt must not be resurrected and
        // graded.
        if (! in_array($attempt->status, ['started', 'in_progress', 'completed'])) {
            return response()->json(['success' => false, 'message' => 'This attempt cannot be submitted.'], 422);
        }

        $result = $this->quiz->finalize($attempt, $request->input('answers', []), auto: false);

        return response()->json(['success' => true, 'data' => $result]);
    }

    /** Full result for a completed attempt (XP, streak, league, ranks). */
    public function result(Request $request, $attemptId)
    {
        $attempt = ExamAttempt::with('exam')->findOrFail($attemptId);

        if ($attempt->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        if ($attempt->status !== 'completed') {
            return response()->json(['success' => false, 'message' => 'This attempt is not completed yet.'], 422);
        }

        return response()->json(['success' => true, 'data' => $this->quiz->buildResult($attempt)]);
    }

    public function myStreak(Request $request)
    {
        $streak = Streak::firstOrCreate(['user_id' => $request->user()->id]);

        // Smallest active milestone above the current streak — the next goal
        // the student can hit. Null when every milestone is already earned.
        $nextMilestone = StreakMilestone::where('is_active', true)
            ->where('required_days', '>', (int) $streak->current_streak)
            ->orderBy('required_days')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'current_streak' => (int) $streak->current_streak,
                'longest_streak' => (int) $streak->longest_streak,
                'last_active_date' => $streak->last_active_date ? $streak->last_active_date->toDateString() : null,
                'next_milestone' => $nextMilestone ? [
                    'day' => (int) $nextMilestone->required_days,
                    'bonus_xp' => (int) $nextMilestone->reward_xp,
                    'name' => $nextMilestone->name,
                ] : null,
            ],
        ]);
    }

    public function xpHistory(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => $this->quiz->xpHistory($request->user()->id, (int) $request->get('limit', 50)),
        ]);
    }

    public function myXpRank(Request $request)
    {
        return response()->json([
            'success' => true,
            'data' => [
                'total_xp' => $this->quiz->totalXp($request->user()->id),
                'rank_all_time' => $this->quiz->generalRank($request->user()->id, 'all_time'),
                'rank_daily' => $this->quiz->generalRank($request->user()->id, 'daily'),
            ],
        ]);
    }

    /**
     * One-call gamification aggregate for the /quizzes page header: XP, ranks,
     * streak, active league membership and quiz-scoped performance stats.
     * Replaces the page's old multi-call phantom contract
     * (quizEngineApi.me() + stats()) with a single authoritative payload.
     */
    public function myProfile(Request $request)
    {
        $userId = $request->user()->id;

        $streak = Streak::firstOrCreate(['user_id' => $userId]);

        $membership = LeagueMembership::with('league')
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->orderByDesc('total_xp_earned')
            ->first();

        // Next league tier above the student's lifetime XP.
        $totalXp = $this->quiz->totalXp($userId);
        $nextLeague = League::where('is_active', true)
            ->where('min_xp', '>', $totalXp)
            ->orderBy('tier_order')
            ->orderBy('min_xp')
            ->first();

        // Quiz-scoped performance stats from the same overview pipeline the
        // performance page uses (limit attempts for one number: completion).
        $quizStats = null;
        try {
            $attemptIds = ExamAttempt::where('user_id', $userId)
                ->where('status', 'completed')
                ->whereHas('exam.category', fn ($q) => $q->where('slug', ExamCategory::QUIZ_SLUG))
                ->limit(500)
                ->pluck('id');
            $answered = \App\Models\StudentAnswer::whereIn('attempt_id', $attemptIds)->count();
            $correct = (int) \App\Models\StudentAnswer::whereIn('attempt_id', $attemptIds)
                ->where('is_correct', true)->count();
            $quizStats = [
                'quizzes_completed' => (int) ExamAttempt::where('user_id', $userId)
                    ->where('status', 'completed')
                    ->whereHas('exam.category', fn ($q) => $q->where('slug', ExamCategory::QUIZ_SLUG))
                    ->count(),
                'questions_answered' => (int) $answered,
                'correct_answers' => $correct,
                'overall_accuracy' => $answered > 0 ? round(($correct / $answered) * 100, 1) : 0,
            ];
        } catch (\Throwable) {
            $quizStats = null; // additive — never block the page
        }

        return response()->json([
            'success' => true,
            'data' => [
                'lifetime_xp' => $totalXp,
                'xp_earned_today' => (int) \App\Models\XpAward::where('user_id', $userId)
                    ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
                    ->sum('xp_amount'),
                'rank_all_time' => $this->quiz->generalRank($userId, 'all_time'),
                'rank_daily' => $this->quiz->generalRank($userId, 'daily'),
                'streak' => [
                    'current_streak' => (int) $streak->current_streak,
                    'longest_streak' => (int) $streak->longest_streak,
                    'is_at_risk' => $streak->last_active_date !== null
                        && $streak->last_active_date->lt(now()->startOfDay()),
                ],
                'my_league' => $membership?->league ? [
                    'id' => $membership->league->id,
                    'name' => $membership->league->name,
                ] : null,
                'next_league' => $nextLeague ? [
                    'id' => $nextLeague->id,
                    'name' => $nextLeague->name,
                    'min_xp' => (int) $nextLeague->min_xp,
                ] : null,
                'xp_to_next_league' => $nextLeague ? max(0, (int) $nextLeague->min_xp - $totalXp) : null,
                'stats' => $quizStats,
            ],
        ]);
    }

    /** General XP leaderboard (separate from League leaderboards). */
    public function xpLeaderboard(Request $request)
    {
        $period = $request->query('period', 'all_time');

        if (! in_array($period, QuizService::GENERAL_PERIODS, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid period.'], 422);
        }

        $ranked = $this->quiz->generalLeaderboard($period, (int) $request->get('limit', 50));

        // Hydrate display names so the SPA leaderboard renders real students
        // instead of falling back to placeholders.
        $userIds = collect($ranked)->pluck('user_id')->unique()->values();
        $names = \App\Models\User::whereIn('id', $userIds)->pluck('name', 'id');
        foreach ($ranked as &$entry) {
            $entry['name'] = $names->get($entry['user_id'], 'Student');
        }
        unset($entry);

        return response()->json([
            'success' => true,
            'data' => $ranked,
        ]);
    }

    private function attemptPayload(ExamAttempt $attempt): array
    {
        return [
            'id' => $attempt->id,
            'exam_id' => $attempt->exam_id,
            'status' => $attempt->status,
            'start_time' => $attempt->start_time,
            'time_limit_seconds' => (int) ($attempt->exam->total_time ?? 1440),
            'remaining_seconds' => $attempt->getRemainingTime(),
            'total_questions' => (int) $attempt->total_questions,
        ];
    }
}
