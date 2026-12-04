<?php

namespace App\Services\Quiz;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamMode;
use App\Models\League;
use App\Models\LeagueLeaderboard;
use App\Models\LeagueMembership;
use App\Models\Streak;
use App\Models\StreakMilestone;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Models\XpAward;
use App\Services\EntitlementService;
use App\Services\ExamSubmissionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The SINGLE authoritative implementation of the Quiz feature.
 *
 * Quiz is an Exam Category (slug 'quiz'); quizzes reuse the existing
 * Exam → Questions → QuestionOptions → ExamAttempt/StudentAnswer pipeline.
 * This service only adds quiz-specific behavior conditionally:
 *
 *   - availability window (Exam.active_from / Exam.active_until)
 *   - optional League contribution (Exam.league_id)
 *   - XP ledger (xp_awards, per-question point values from the DB)
 *   - participation streak + admin-configured streak milestones
 *
 * Security model: the server is the only source of truth for scoring, points,
 * duration, availability, eligibility, expiration, XP, streak, milestones,
 * league points and ranks. The frontend never supplies any of these values.
 */
class QuizService
{
    public const GENERAL_PERIODS = ['daily', 'weekly', 'monthly', 'yearly', 'all_time'];

    public function __construct(private ExamSubmissionService $submission)
    {
    }

    /* ------------------------------------------------------------------
     | Availability
     | ------------------------------------------------------------------ */

    /**
     * Validate that the student may START this quiz right now.
     * Server time is authoritative — the frontend timer is never trusted.
     *
     * @return array{ok: bool, message?: string, code?: string}
     */
    public function canStart(?User $user, Exam $exam): array
    {
        if (! $exam->isQuiz()) {
            return ['ok' => false, 'message' => 'This exam is not a Quiz.', 'code' => 'NOT_A_QUIZ'];
        }

        if (! $exam->is_active) {
            return ['ok' => false, 'message' => 'This Quiz is not published.', 'code' => 'QUIZ_NOT_AVAILABLE'];
        }

        $now = now();
        if ($exam->active_from && $now->lt($exam->active_from)) {
            return ['ok' => false, 'message' => 'This Quiz has not started yet.', 'code' => 'QUIZ_NOT_STARTED', 'starts_at' => $exam->active_from];
        }
        if ($exam->active_until && $now->gt($exam->active_until)) {
            return ['ok' => false, 'message' => 'This Quiz has ended.', 'code' => 'QUIZ_EXPIRED', 'ended_at' => $exam->active_until];
        }

        if (! EntitlementService::canAccess($user, $exam->audience ?? 'public', $exam)) {
            return ['ok' => false, 'message' => 'This Quiz is not included in your current subscription plan.', 'code' => 'INSUFFICIENT_ENTITLEMENT'];
        }

        if ($exam->questions()->count() === 0) {
            return ['ok' => false, 'message' => 'This Quiz has no questions yet.', 'code' => 'NO_QUESTIONS'];
        }

        return ['ok' => true];
    }

    /**
     * Lifecycle status of a quiz relative to its availability window.
     * One of: 'upcoming' | 'active' | 'expired'. Consumed by
     * QuizController::index/show (card badges) and the ?status= filter.
     */
    public function availabilityStatus(Exam $exam): string
    {
        $now = now();

        if ($exam->active_from && $now->lt($exam->active_from)) {
            return 'upcoming';
        }
        if ($exam->active_until && $now->gt($exam->active_until)) {
            return 'expired';
        }
        if (! $exam->is_active) {
            return 'expired';
        }

        return 'active';
    }

    /* ------------------------------------------------------------------
     | Start / resume
     | ------------------------------------------------------------------ */

    /**
     * Start (or resume) a quiz attempt.
     *
     * @return array
     */
    public function start(?User $user, Exam $exam): array
    {
        $check = $this->canStart($user, $exam);
        if (! $check['ok']) {
            return $check;
        }

        // One attempt per quiz per student — enforced inside a transaction
        // with a serialized row-level guard so double-clicks, two tabs, or
        // racing requests cannot create two attempts (spec §4/§34). The DB
        // unique index on live quiz attempts is the backstop: if a racing
        // request wins the insert race, the loser resumes the winner's
        // attempt instead of 500-ing.
        try {
            $attempt = DB::transaction(function () use ($user, $exam) {
            // MySQL advisory lock serializes concurrent starts for this
            // user+exam pair across connections. SQLite (tests) has no
            // get_lock and no real concurrency, so it is skipped there.
            $useAdvisoryLock = DB::getDriverName() === 'mysql';
            $lockKey = $this->startLockKey($user->id, $exam->id);

            if ($useAdvisoryLock) {
                DB::select('select get_lock(?, 5)', [$lockKey]);
            }

            try {
                $resumable = ExamAttempt::where('user_id', $user->id)
                    ->where('exam_id', $exam->id)
                    ->whereIn('status', ['started', 'in_progress'])
                    ->first();

                if ($resumable) {
                    return ['ok' => true, 'attempt' => $resumable, 'resumed' => true];
                }

                $completed = ExamAttempt::where('user_id', $user->id)
                    ->where('exam_id', $exam->id)
                    ->where('status', 'completed')
                    ->exists();

                if ($completed) {
                    return ['ok' => false, 'message' => 'You have already completed this Quiz.', 'code' => 'QUIZ_ALREADY_COMPLETED'];
                }

                $created = ExamAttempt::create([
                    'user_id' => $user->id,
                    'exam_id' => $exam->id,
                    'source' => 'quiz',
                    // Stamp the canonical 'gaming' exam mode: quiz attempts are
                    // launched from the gaming-style quiz player, and the results
                    // page / per-mode analytics render this value (NULL previously
                    // rendered a blank mode badge and dropped attempts from
                    // by-mode breakdowns).
                    'exam_mode_id' => ExamMode::where('name', 'gaming')->value('id'),
                    'start_time' => now(),
                    'expires_at' => $exam->getExpiresAtFor(),
                    'status' => 'started',
                    'attempt_status' => 'active',
                    'total_questions' => $exam->questions()->count(),
                    'time_taken' => 0,
                ]);

                return ['ok' => true, 'attempt' => $created, 'resumed' => false];
            } finally {
                if ($useAdvisoryLock) {
                    DB::select('select release_lock(?)', [$lockKey]);
                }
            }
            });
        } catch (\Illuminate\Database\QueryException $e) {
            if (! $this->isDuplicateAttempt($e)) {
                throw $e;
            }

            // Lost the insert race at the DB level. Resolve to the same
            // resume / already-completed semantics as a serialized start.
            $resumable = ExamAttempt::where('user_id', $user->id)
                ->where('exam_id', $exam->id)
                ->whereIn('status', ['started', 'in_progress'])
                ->first();
            if ($resumable) {
                return ['ok' => true, 'attempt' => $resumable, 'resumed' => true];
            }

            $completed = ExamAttempt::where('user_id', $user->id)
                ->where('exam_id', $exam->id)
                ->where('status', 'completed')
                ->exists();
            if ($completed) {
                return ['ok' => false, 'message' => 'You have already completed this Quiz.', 'code' => 'QUIZ_ALREADY_COMPLETED'];
            }

            throw $e;
        }

        return $attempt;
    }

    /**
     * Whether the QueryException is the single-quiz-attempt unique index
     * rejecting a concurrent duplicate insert (MySQL/MariaDB 1062/1022,
     * SQLSTATE 23000).
     */
    private function isDuplicateAttempt(\Illuminate\Database\QueryException $e): bool
    {
        $pdoCode = $e->getPrevious()?->errorInfo[1] ?? null;

        return in_array($pdoCode, [1062, 1022], true)
            || str_contains($e->getMessage(), 'exam_attempts_single_quiz_attempt_unique');
    }

    /**
     * Named-lock key serializing quiz starts per user+exam. get_lock works
     * across connections, unlike an application-level if() check.
     */
    private function startLockKey(int $userId, int $examId): string
    {
        return "quiz_start:{$userId}:{$examId}";
    }

    /**
     * The student-facing question payload.
     *
     * SECURITY: never includes is_correct, answer keys, explanations or any
     * correctness hint — only ids, text, order and the option list.
     */
    public function questionsPayload(Exam $exam): array
    {
        return $exam->questions()
            ->with('questionOptions:id,question_id,option_label,option_text')
            ->get()
            ->map(function ($question) {
                return [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'points' => (int) ($question->pivot->points ?? $question->points ?? 1),
                    'order_number' => $question->pivot->order_number,
                    'options' => $question->questionOptions->map(fn ($o) => [
                        'id' => $o->id,
                        'label' => $o->option_label,
                        'text' => $o->option_text,
                    ])->values(),
                ];
            })
            ->values()
            ->toArray();
    }

    /* ------------------------------------------------------------------
     | Finalization (the one authoritative pipeline)
     | ------------------------------------------------------------------ */

    /**
     * Finalize an attempt. Manual submit and auto-expiry BOTH go through this
     * method so there is exactly one scoring pipeline.
     *
     * Idempotent + concurrency-safe: the attempt row is locked; a second
     * concurrent call (e.g. the student's submit racing the scheduler) blocks
     * on the lock and then sees status = completed, returning the stored
     * result instead of scoring twice.
     */
    public function finalize(ExamAttempt $attempt, array $answers = [], bool $auto = false): array
    {
        return DB::transaction(function () use ($attempt, $answers, $auto) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new \RuntimeException("Quiz attempt {$attempt->id} not found.");
            }

            if ($locked->status === 'completed') {
                return $this->buildResult($locked, wasFinalizedNow: false);
            }

            $exam = $locked->exam()->with('category', 'league')->first();
            if (! $exam || ! $exam->isQuiz()) {
                throw new \RuntimeException("Attempt {$attempt->id} is not a Quiz attempt.");
            }

            $isExpired = $locked->hasTimeExpired();
            if ($isExpired) {
                $locked->update(['time_expired' => true]);
            }

            // 1) Grade through the SAME pipeline every other exam uses.
            $this->submission->processSubmission($locked, $answers);

            // 2) Persist authoritative totals on the attempt.
            $locked->update([
                'completed_at' => now(),
                'points' => (int) StudentAnswer::where('attempt_id', $locked->id)
                    ->where('is_correct', true)
                    ->sum('points'),
            ]);

            $result = [
                'attempt_id' => $locked->id,
                'auto_submitted' => (bool) $auto || $isExpired,
                'time_expired' => (bool) $isExpired,
                'score' => (float) $locked->score,
                'correct_answers' => (int) $locked->correct_answers,
                'wrong_answers' => (int) $locked->wrong_answers,
                'skipped_answers' => (int) $locked->skipped_answers,
                'total_questions' => (int) $locked->total_questions,
                // completed_at was just persisted above, so both time fields
                // are authoritative (server clock, same instant as scoring).
                'submitted_at' => $locked->completed_at ? $locked->completed_at->toIso8601String() : null,
                'time_used_seconds' => $locked->start_time && $locked->completed_at
                    ? max(0, (int) $locked->start_time->diffInSeconds($locked->completed_at))
                    : 0,
            ];

            // 3-7) XP ledger, participation streak, milestone reward, league
            //      contribution and ranks — shared with the standard exam-flow
            //      completion path so a Quiz attempted through gaming mode
            //      earns exactly the same gamification.
            $result = array_merge($result, $this->awardForSubmission($locked));

            return $result;
        });
    }

    /**
     * Gamification ledger for a graded Quiz attempt: per-question XP awards,
     * participation streak, streak milestone, league contribution and ranks.
     *
     * Called by finalize() (quiz-engine path) and submitExam() (standard
     * exam-flow path, where the attempt was graded through the regular exam
     * submission pipeline). Every award is idempotent via its ledger key, so
     * a path that runs twice can never double-award.
     */
    public function awardForSubmission(ExamAttempt $attempt): array
    {
        $exam = $attempt->exam()->with('category', 'league')->first();

        $result = [];

        // 3) XP ledger — question point values come from the DB, never
        //    from the request. One award per correct question, each with
        //    its own idempotency key (DB unique constraint as backstop).
        //    league_id is stamped ONLY when the student is an active
        //    member of the quiz's league, so the leaderboard rebuild can
        //    safely aggregate xp_awards by league.
        $leagueIdForAwards = $this->leagueIdForAwards($attempt, $exam);

        $questionXp = 0;
        $awardedCount = 0;
        StudentAnswer::where('attempt_id', $attempt->id)->get()->each(function (StudentAnswer $answer) use ($attempt, $exam, $leagueIdForAwards, &$questionXp, &$awardedCount) {
            if (! $answer->is_correct) {
                return;
            }

            $points = (int) ($answer->points ?? 1);
            $questionXp += $points;

            if ($this->award([
                'user_id' => $attempt->user_id,
                'source_type' => XpAward::SOURCE_QUESTION_CORRECT,
                'source_id' => $answer->question_id,
                'xp_amount' => $points,
                'description' => 'Correct answer in "'.$exam->exam_title.'"',
                'exam_id' => $exam->id,
                'league_id' => $leagueIdForAwards,
                'idempotency_key' => "quiz:{$attempt->id}:question:{$answer->question_id}",
            ])) {
                $awardedCount++;
            }
        });

        $result['question_xp'] = $questionXp;
        $result['xp_awarded_count'] = $awardedCount;

        // 4) Participation streak (a finalized attempt counts regardless
        //    of score — participation is separate from correctness).
        $streak = $this->recordParticipation($attempt->user_id);
        $result['streak'] = $streak;

        // 5) Streak milestone reward — at most once per streak cycle.
        $milestone = $this->awardMilestone($attempt->user_id, $streak, $exam->id);
        $result['streak_reward_xp'] = $milestone['xp'];
        $result['milestone_awarded'] = $milestone['awarded'];
        $result['milestone'] = $milestone['milestone'];

        // 6) Optional League contribution (only for active members of the
        //    quiz's specific league).
        $league = $this->recordLeagueContribution($attempt, $exam, $questionXp);
        $result['league'] = $league['league'];
        $result['league_points'] = $league['points'];

        // 7) Ranks are computed server-side from the ledger/leaderboards.
        $result['league_rank'] = $league['league']
            ? $this->leagueRank($league['league']['id'], $attempt->user_id, LeagueLeaderboard::PERIOD_ALL_TIME)
            : null;
        $result['general_rank'] = $this->generalRank($attempt->user_id, 'all_time');
        $result['general_rank_daily'] = $this->generalRank($attempt->user_id, 'daily');

        $result['total_xp_this_quiz'] = $questionXp + $milestone['xp'];

        return $result;
    }

    /**
     * Gamification awards for a Quiz attempt completed through the STANDARD
     * exam flow (gaming mode via submitExam). The exam pipeline already
     * graded and marked the attempt completed — only the XP/streak/league
     * ledger is missing, so it is awarded here.
     *
     * Returns null (never throws) when the attempt is not a completed Quiz —
     * the exam submission flow must keep working unchanged for every other
     * exam category.
     */
    public function awardForCompletedAttempt(ExamAttempt $attempt): ?array
    {
        try {
            if ($attempt->status !== 'completed') {
                return null;
            }

            $exam = $attempt->exam()->with('category', 'league')->first();
            if (! $exam || ! $exam->isQuiz()) {
                return null;
            }

            return $this->awardForSubmission($attempt);
        } catch (\Throwable $e) {
            // Gamification must never break exam submission.
            Log::warning('Quiz gamification award failed for exam-flow attempt', [
                'attempt_id' => $attempt->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /* ------------------------------------------------------------------
     | Streak + milestones
     | ------------------------------------------------------------------ */

    public function recordParticipation(int $userId): array
    {
        // Lock the streak row so two concurrent finalizes (different quiz
        // attempts, same student) serialize their read-modify-write.
        $streak = Streak::where('user_id', $userId)->lockForUpdate()->first();

        if (! $streak) {
            try {
                $streak = Streak::create([
                    'user_id' => $userId,
                    'current_streak' => 0,
                    'longest_streak' => 0,
                ]);
            } catch (QueryException $e) {
                // Another concurrent finalize created it first.
                if (! static::isDuplicateKeyError($e)) {
                    throw $e;
                }
                $streak = Streak::where('user_id', $userId)->lockForUpdate()->first();
            }
        }

        $today = now()->toDateString();
        $last = $streak->last_active_date ? $streak->last_active_date->toDateString() : null;

        if ($last === $today) {
            // Already counted today — no change.
        } elseif ($last === now()->subDay()->toDateString()) {
            $streak->current_streak = (int) $streak->current_streak + 1;
        } else {
            // First participation, or a missed day reset the streak.
            $streak->current_streak = 1;
        }

        $streak->longest_streak = max((int) $streak->longest_streak, (int) $streak->current_streak);
        $streak->last_active_date = $today;
        $streak->save();

        return [
            'current_streak' => (int) $streak->current_streak,
            'longest_streak' => (int) $streak->longest_streak,
            'last_active_date' => $today,
        ];
    }

    /**
     * Award a streak milestone when the current streak hits a configured
     * milestone. Idempotent per streak cycle: a milestone can only be earned
     * again after the streak resets and a new cycle reaches it again.
     *
     * @return array{awarded: bool, xp: int, milestone: ?array}
     */
    public function awardMilestone(int $userId, array $streak, ?int $examId = null): array
    {
        $current = (int) ($streak['current_streak'] ?? 0);
        $none = ['awarded' => false, 'xp' => 0, 'milestone' => null];

        if ($current < 1) {
            return $none;
        }

        $milestone = StreakMilestone::where('is_active', true)
            ->where('required_days', $current)
            ->first();

        if (! $milestone) {
            return $none;
        }

        // Cycle start = the day this streak run began.
        $cycleStart = Carbon::parse($streak['last_active_date'])
            ->subDays($current - 1)
            ->toDateString();

        $key = "streak_milestone:{$userId}:{$milestone->id}:{$cycleStart}";

        $awarded = $this->award([
            'user_id' => $userId,
            'source_type' => XpAward::SOURCE_STREAK_MILESTONE,
            'source_id' => $milestone->id,
            'xp_amount' => (int) $milestone->reward_xp,
            'description' => "{$milestone->name} streak milestone",
            'exam_id' => $examId,
            'idempotency_key' => $key,
        ]);

        return [
            'awarded' => $awarded,
            'xp' => $awarded ? (int) $milestone->reward_xp : 0,
            'milestone' => $awarded ? [
                'id' => $milestone->id,
                'name' => $milestone->name,
                'required_days' => $milestone->required_days,
                'reward_xp' => (int) $milestone->reward_xp,
            ] : null,
        ];
    }

    /* ------------------------------------------------------------------
     | League contribution
     | ------------------------------------------------------------------ */

    /**
     * Award league points ONLY for the quiz's specific league and only when
     * the student is an active member of it. Every league keeps its own
     * leaderboard rows (league_id scoped).
     *
     * @return array{league: ?array, points: int}
     */
    public function recordLeagueContribution(ExamAttempt $attempt, Exam $exam, int $questionXp): array
    {
        $none = ['league' => null, 'points' => 0];

        if (! $exam->league_id || $questionXp <= 0) {
            return $none;
        }

        $league = League::find($exam->league_id);
        if (! $league || ! $league->is_active) {
            return $none;
        }

        $membership = LeagueMembership::where('user_id', $attempt->user_id)
            ->where('league_id', $league->id)
            ->where('is_active', true)
            ->first();

        if (! $membership) {
            return $none;
        }

        // Running totals on the membership.
        $membership->total_xp_earned = (int) $membership->total_xp_earned + $questionXp;
        $membership->quizzes_completed = (int) $membership->quizzes_completed + 1;
        $membership->save();

        // Per-period leaderboard rows (upsert, unique keyed per window).
        foreach ($this->leaguePeriodWindows() as $period => [$start, $end]) {
            $this->upsertLeagueRow($league->id, $attempt->user_id, $period, $start, $end, $questionXp);
        }

        // Recalculate ranks for every window the row touched.
        foreach ($this->leaguePeriodWindows() as $period => [$start, $end]) {
            LeagueLeaderboard::recalculateRanks($league->id, $period, $start->toDateString());
        }

        return [
            'league' => [
                'id' => $league->id,
                'name' => $league->name,
                'slug' => $league->slug,
            ],
            'points' => $questionXp,
        ];
    }

    /**
     * The league a quiz's XP should be stamped with, or null unless the
     * student is an active member of that league.
     */
    private function leagueIdForAwards(ExamAttempt $attempt, Exam $exam): ?int
    {
        if (! $exam->league_id) {
            return null;
        }

        $league = League::find($exam->league_id);
        if (! $league || ! $league->is_active) {
            return null;
        }

        $membership = LeagueMembership::where('user_id', $attempt->user_id)
            ->where('league_id', $exam->league_id)
            ->where('is_active', true)
            ->exists();

        return $membership ? $exam->league_id : null;
    }

    /**
     * Atomically upsert a league leaderboard row. Two concurrent finalizes of
     * different attempts in the same league must not lost-update total_xp or
     * abort on a duplicate insert, so the row is incremented with an atomic
     * UPDATE first and the INSERT path catches a concurrent winner.
     */
    private function upsertLeagueRow(int $leagueId, int $userId, string $period, Carbon $start, Carbon $end, int $xp): void
    {
        $key = [
            'league_id' => $leagueId,
            'user_id' => $userId,
            'period_type' => $period,
            'period_start' => $start->toDateString(),
        ];

        try {
            $updated = LeagueLeaderboard::where($key)->increment('total_xp', $xp);

            if ($updated === 0) {
                LeagueLeaderboard::create(array_merge($key, [
                    'period_end' => $end->toDateString(),
                    'total_xp' => $xp,
                    'quizzes_completed' => 1,
                ]));
            } else {
                LeagueLeaderboard::where($key)->increment('quizzes_completed');
            }
        } catch (QueryException $e) {
            if (! static::isDuplicateKeyError($e)) {
                throw $e;
            }

            // A concurrent finalize inserted the row first — fold in our XP.
            LeagueLeaderboard::where($key)->increment('total_xp', $xp);
            LeagueLeaderboard::where($key)->increment('quizzes_completed');
        }
    }

    /* ------------------------------------------------------------------
     | Leaderboards & ranks (computed server-side)
     | ------------------------------------------------------------------ */

    public function generalLeaderboard(string $period = 'all_time', int $limit = 50): array
    {
        $query = XpAward::query();
        if ($period !== 'all_time') {
            $query->whereBetween('created_at', $this->periodRange($period));
        }

        $rows = $query->selectRaw('user_id, SUM(xp_amount) as total_xp, COUNT(*) as awards')
            ->groupBy('user_id')
            ->orderByDesc('total_xp')
            ->limit(max(1, min($limit, 200)))
            ->get();

        $ranked = [];
        $position = 0;
        $lastTotal = null;
        $rank = 0;

        foreach ($rows as $row) {
            $position++;
            if ($lastTotal === null || (int) $row->total_xp < $lastTotal) {
                $rank = $position;
            }
            $lastTotal = (int) $row->total_xp;

            $ranked[] = [
                'rank' => $rank,
                'user_id' => (int) $row->user_id,
                'total_xp' => (int) $row->total_xp,
                'awards' => (int) $row->awards,
            ];
        }

        return $ranked;
    }

    public function generalRank(int $userId, string $period = 'all_time'): int
    {
        $query = XpAward::query();
        if ($period !== 'all_time') {
            $query->whereBetween('created_at', $this->periodRange($period));
        }

        $totals = $query->selectRaw('user_id, SUM(xp_amount) as total_xp')
            ->groupBy('user_id')
            ->orderByDesc('total_xp')
            ->get();

        $position = 0;
        $lastTotal = null;
        $rank = 0;

        foreach ($totals as $row) {
            $position++;
            if ($lastTotal === null || (int) $row->total_xp < $lastTotal) {
                $rank = $position;
            }
            $lastTotal = (int) $row->total_xp;

            if ((int) $row->user_id === $userId) {
                return $rank;
            }
        }

        return 0; // no XP yet
    }

    public function leagueLeaderboard(League $league, string $period = 'all_time', int $limit = 50): array
    {
        [$start] = $this->leaguePeriodWindows()[$period] ?? $this->leaguePeriodWindows()['all_time'];

        return LeagueLeaderboard::where('league_id', $league->id)
            ->where('period_type', $period)
            ->whereDate('period_start', $start->toDateString())
            ->with('user:id,name')
            ->orderByDesc('total_xp')
            ->limit(max(1, min($limit, 200)))
            ->get()
            ->map(fn ($row) => [
                'rank' => (int) $row->rank,
                'user' => ['id' => $row->user?->id, 'name' => $row->user?->name],
                'total_xp' => (int) $row->total_xp,
                'quizzes_completed' => (int) $row->quizzes_completed,
            ])
            ->values()
            ->toArray();
    }

    public function leagueRank(int $leagueId, int $userId, string $period = 'all_time'): ?int
    {
        [$start] = $this->leaguePeriodWindows()[$period] ?? $this->leaguePeriodWindows()['all_time'];

        $row = LeagueLeaderboard::where('league_id', $leagueId)
            ->where('user_id', $userId)
            ->where('period_type', $period)
            ->whereDate('period_start', $start->toDateString())
            ->first();

        return $row?->rank;
    }

    /* ------------------------------------------------------------------
     | XP history / totals
     | ------------------------------------------------------------------ */

    public function totalXp(int $userId): int
    {
        return (int) XpAward::where('user_id', $userId)->sum('xp_amount');
    }

    public function xpHistory(int $userId, int $limit = 50): array
    {
        return XpAward::where('user_id', $userId)
            ->with('exam:id,exam_title')
            ->with('league:id,name')
            ->orderByDesc('created_at')
            ->limit(max(1, min($limit, 200)))
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'source_type' => $a->source_type,
                'source_id' => $a->source_id,
                'xp_amount' => (int) $a->xp_amount,
                'description' => $a->description,
                'exam' => $a->exam ? ['id' => $a->exam->id, 'title' => $a->exam->exam_title] : null,
                'league' => $a->league ? ['id' => $a->league->id, 'name' => $a->league->name] : null,
                'created_at' => $a->created_at,
            ])
            ->values()
            ->toArray();
    }

    /* ------------------------------------------------------------------
     | Result reconstruction (for already-finalized attempts)
     | ------------------------------------------------------------------ */

    public function buildResult(ExamAttempt $attempt, bool $wasFinalizedNow = true): array
    {
        $exam = $attempt->exam()->with('category', 'league')->first();

        $questionXp = (int) StudentAnswer::where('attempt_id', $attempt->id)
            ->where('is_correct', true)
            ->sum('points');

        $streak = Streak::where('user_id', $attempt->user_id)->first();

        // Milestone awards are stamped with the triggering exam_id, so a
        // replayed submit can still report the reward that was granted.
        $milestoneAward = XpAward::where('user_id', $attempt->user_id)
            ->where('exam_id', $attempt->exam_id)
            ->where('source_type', XpAward::SOURCE_STREAK_MILESTONE)
            ->first();
        $milestoneXp = $milestoneAward ? (int) $milestoneAward->xp_amount : 0;

        // Resolve the full milestone (day badge + name) so the result page can
        // render a proper celebration. Falls back to the legacy reward-only
        // shape when the source row no longer exists (e.g. milestone deleted).
        $milestoneDetail = null;
        if ($milestoneAward && $milestoneAward->source_id) {
            $milestone = StreakMilestone::find($milestoneAward->source_id);
            if ($milestone) {
                $milestoneDetail = [
                    'id' => (int) $milestone->id,
                    'name' => $milestone->name,
                    'required_days' => (int) $milestone->required_days,
                    'reward_xp' => (int) $milestone->reward_xp,
                ];
            }
        }

        $league = $exam?->league;
        $leaguePoints = 0;
        $leagueRank = null;

        if ($league && $league->is_active
            && LeagueMembership::where('user_id', $attempt->user_id)
                ->where('league_id', $league->id)
                ->where('is_active', true)
                ->exists()) {
            $leaguePoints = (int) XpAward::where('user_id', $attempt->user_id)
                ->where('exam_id', $attempt->exam_id)
                ->where('league_id', $league->id)
                ->sum('xp_amount');
            $leagueRank = $this->leagueRank($league->id, $attempt->user_id, LeagueLeaderboard::PERIOD_ALL_TIME);
        }

        return [
            'attempt_id' => $attempt->id,
            'auto_submitted' => (bool) $attempt->time_expired,
            'time_expired' => (bool) $attempt->time_expired,
            'score' => (float) $attempt->score,
            // Mode for the results-page badge. Legacy quiz attempts have a
            // NULL exam_mode_id (the quiz start path didn't stamp it), so
            // resolve a truthful label instead of rendering nothing.
            'mode' => $attempt->examMode?->name ?? ($attempt->source === 'quiz' ? 'gaming' : null),
            'correct_answers' => (int) ($attempt->correct_answers ?? 0),
            'wrong_answers' => (int) ($attempt->wrong_answers ?? 0),
            'skipped_answers' => (int) ($attempt->skipped_answers ?? 0),
            'total_questions' => (int) ($attempt->total_questions ?? 0),
            // Surface the persisted completion time so a re-fetched result
            // (GET /quizzes/attempts/{id}/result) shows the same submitted_at
            // and time_used_seconds as the live finalize response.
            'submitted_at' => $attempt->completed_at ? $attempt->completed_at->toIso8601String() : null,
            'time_used_seconds' => $attempt->start_time && $attempt->completed_at
                ? max(0, (int) $attempt->start_time->diffInSeconds($attempt->completed_at))
                : 0,
            // Avg seconds per question: per-answer times preferred, wall-clock
            // fallback for attempts submitted without timing (older quiz flows).
            'average_time_per_question' => (function () use ($attempt): float {
                $totalQuestions = (int) ($attempt->total_questions ?? 0);
                if ($totalQuestions <= 0) {
                    return 0;
                }
                $summed = (float) StudentAnswer::where('attempt_id', $attempt->id)
                    ->whereNotNull('time_taken_seconds')
                    ->sum('time_taken_seconds');
                if ($summed > 0) {
                    return round($summed / $totalQuestions, 2);
                }
                $wallClock = $attempt->start_time && $attempt->completed_at
                    ? max(0, (int) $attempt->start_time->diffInSeconds($attempt->completed_at))
                    : (int) ($attempt->time_taken ?? 0);

                return $wallClock > 0 ? round($wallClock / $totalQuestions, 2) : 0;
            })(),
            'question_xp' => $questionXp,
            // Replay the awarded-count from the ledger instead of a flat 0:
            // finalize() reports the real count on the live response, so a
            // re-fetch must agree with it (idempotency keys are per-attempt).
            'xp_awarded_count' => (int) XpAward::where('user_id', $attempt->user_id)
                ->where('idempotency_key', 'like', "quiz:{$attempt->id}:question:%")
                ->count(),
            'streak' => $streak ? [
                'current_streak' => (int) $streak->current_streak,
                'longest_streak' => (int) $streak->longest_streak,
                'last_active_date' => $streak->last_active_date ? $streak->last_active_date->toDateString() : null,
            ] : null,
            'streak_reward_xp' => $milestoneXp,
            'milestone_awarded' => $milestoneXp > 0,
            'milestone' => $milestoneXp > 0
                ? ($milestoneDetail ?? ['reward_xp' => $milestoneXp])
                : null,
            'league' => $league ? ['id' => $league->id, 'name' => $league->name, 'slug' => $league->slug] : null,
            'league_points' => $leaguePoints,
            'league_rank' => $leagueRank,
            'general_rank' => $this->generalRank($attempt->user_id, 'all_time'),
            'general_rank_daily' => $this->generalRank($attempt->user_id, 'daily'),
            'total_xp_this_quiz' => $questionXp + $milestoneXp,

            // Per-question review — only for finalised attempts, so the answer
            // key never leaves the server before submission.
            'answered_questions' => (int) ($attempt->total_questions ?? 0)
                - (int) ($attempt->skipped_answers ?? 0),
            'unanswered_questions' => (int) ($attempt->skipped_answers ?? 0),
            'percentage' => (float) ($attempt->score ?? 0),
            'questions' => $this->reviewQuestions($attempt),
        ];
    }

    /**
     * Per-question review block for a completed attempt: student answer,
     * correct answer, correctness and explanation. Post-submission only.
     */
    private function reviewQuestions(ExamAttempt $attempt): array
    {
        $examQuestions = DB::table('exam_questions')
            ->where('exam_id', $attempt->exam_id)
            ->orderBy('order_number')
            ->get();

        if ($examQuestions->isEmpty()) {
            return [];
        }

        $questions = \App\Models\Question::with(['questionOptions:id,question_id,option_label,option_text,is_correct'])
            ->whereIn('id', $examQuestions->pluck('question_id'))
            ->get()
            ->keyBy('id');

        $answers = StudentAnswer::where('attempt_id', $attempt->id)
            ->get()
            ->keyBy('question_id');

        $review = [];
        $position = 0;
        foreach ($examQuestions as $eq) {
            $question = $questions->get($eq->question_id);
            if (! $question) {
                continue; // deleted question — skip, don't break the review
            }
            $position++;

            $answer = $answers->get($eq->question_id);
            $selectedOptionId = $answer?->selected_option_id;

            $review[] = [
                'question_id' => (int) $eq->question_id,
                'position' => $position,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'answered' => $selectedOptionId !== null || ($answer?->answer_text !== null && $answer?->answer_text !== ''),
                'is_correct' => (bool) $answer?->is_correct,
                'selected_option_id' => $selectedOptionId !== null ? (int) $selectedOptionId : null,
                'explanation' => $question->explanation ?? null,
                'options' => $question->questionOptions->map(fn ($o) => [
                    'option_id' => (int) $o->id,
                    'option_text' => $o->option_text,
                    'is_correct' => (bool) $o->is_correct,
                    'selected' => $selectedOptionId !== null && (int) $o->id === (int) $selectedOptionId,
                ])->values()->toArray(),
            ];
        }

        return $review;
    }

    /* ------------------------------------------------------------------
     | Helpers
     | ------------------------------------------------------------------ */

    /**
     * Insert an XP award, suppressing duplicates via the unique
     * idempotency_key.
     *
     * Two DIFFERENT attempts for the same user can finalize concurrently
     * (e.g. two quiz tabs) and reach the same milestone key. Under MySQL
     * REPEATABLE READ the pre-check cannot see the other transaction's
     * uncommitted row, so the INSERT itself is the real guard: a duplicate
     * key is caught and treated as "already awarded" instead of rolling
     * back the whole finalization.
     */
    private function award(array $attributes): bool
    {
        if (XpAward::where('idempotency_key', $attributes['idempotency_key'])->exists()) {
            return false;
        }

        try {
            XpAward::create($attributes);

            return true;
        } catch (QueryException $e) {
            if (! static::isDuplicateKeyError($e)) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Whether a query exception is a unique-constraint violation.
     * MySQL error 1062, SQLite error 19.
     */
    private static function isDuplicateKeyError(QueryException $e): bool
    {
        $code = isset($e->errorInfo[1]) ? (int) $e->errorInfo[1] : 0;

        return $code === 1062 || $code === 19;
    }

    private function periodRange(string $period): array
    {
        return match ($period) {
            'daily' => [now()->startOfDay(), now()->endOfDay()],
            'weekly' => [now()->startOfWeek(), now()->endOfWeek()],
            'monthly' => [now()->startOfMonth(), now()->endOfMonth()],
            'yearly' => [now()->startOfYear(), now()->endOfYear()],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }

    private function leaguePeriodWindows(): array
    {
        return [
            LeagueLeaderboard::PERIOD_DAILY => [now()->startOfDay(), now()->endOfDay()],
            LeagueLeaderboard::PERIOD_WEEKLY => [now()->startOfWeek(), now()->endOfWeek()],
            LeagueLeaderboard::PERIOD_MONTHLY => [now()->startOfMonth(), now()->endOfMonth()],
            LeagueLeaderboard::PERIOD_ALL_TIME => [Carbon::parse('2000-01-01'), now()->addYears(5)],
        ];
    }
}
