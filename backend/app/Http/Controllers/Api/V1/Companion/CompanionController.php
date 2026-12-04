<?php

namespace App\Http\Controllers\Api\V1\Companion;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Blueprint;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\UserActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Exam-companion endpoints (Companion Exposure phase).
 *
 * Everything here is DERIVED from existing tables — exam_attempts,
 * student_answers, blueprints/blueprint_courses and user_activity_logs.
 * No new data model is introduced by this controller.
 *
 * All routes are student-scoped (auth:sanctum + role:student).
 */
class CompanionController extends BaseController
{
    /**
     * GET /companion/today
     * One payload for the Home "Today" card: streak, continue-exam,
     * weak course, today's activity and recent accuracy.
     */
    public function today(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $userId = $user->id;

            // Continue: most recent started attempt that has not expired.
            $continueExam = ExamAttempt::where('user_id', $userId)
                ->whereIn('status', ['started', 'in_progress'])
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->with(['exam:id,exam_title,total_time'])
                ->orderByDesc('created_at')
                ->first();

            // Today's answered/correct via student_answers joined to the
            // user's attempts (student_answers has no user_id column).
            $today = DB::table('student_answers as sa')
                ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
                ->where('ea.user_id', $userId)
                ->whereDate('sa.answered_at', today())
                ->selectRaw('COUNT(*) as answered, SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) as correct')
                ->first();

            $week = $this->accuracySince($userId, now()->subDays(7));
            $weakCourse = $this->weakCourse($userId);

            return $this->successResponse([
                'streak' => $this->streak($userId),
                'continue_exam' => $continueExam ? [
                    'attempt_id' => $continueExam->id,
                    'exam_id' => $continueExam->exam_id,
                    'exam_title' => $continueExam->exam->exam_title ?? null,
                    'total_questions' => $continueExam->total_questions,
                    'started_at' => $continueExam->created_at?->toIso8601String(),
                ] : null,
                'today' => [
                    'answered' => (int) ($today->answered ?? 0),
                    'correct' => (int) ($today->correct ?? 0),
                ],
                'recent_accuracy' => $week,
                'weak_course' => $weakCourse,
            ], 'Companion data');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to build companion data', $e);
        }
    }

    /**
     * GET /progress/overview
     * Server-derived performance summary for the Progress tab.
     */
    public function overview(Request $request): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $totals = DB::table('student_answers as sa')
                ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
                ->where('ea.user_id', $userId)
                ->selectRaw('COUNT(*) as answered,
                    SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) as correct,
                    SUM(sa.time_taken_seconds) as time_seconds')
                ->first();

            $attempts = ExamAttempt::where('user_id', $userId)
                ->where('status', 'completed')
                ->whereNotNull('score')
                ->orderBy('created_at')
                ->get(['id', 'exam_id', 'score', 'created_at']);

            $scores = $attempts->pluck('score')->map(fn ($s) => (float) $s);

            $activeDays = (int) ExamAttempt::where('user_id', $userId)
                ->selectRaw('COUNT(DISTINCT DATE(created_at)) as d')->value('d');

            return $this->successResponse([
                'attempts_completed' => $attempts->count(),
                'questions_answered' => (int) ($totals->answered ?? 0),
                'questions_correct' => (int) ($totals->correct ?? 0),
                'overall_accuracy' => $this->pct($totals->correct ?? 0, $totals->answered ?? 0),
                'recent_accuracy_7d' => $this->accuracySince($userId, now()->subDays(7)),
                'recent_accuracy_30d' => $this->accuracySince($userId, now()->subDays(30)),
                'avg_score' => $scores->count() ? round($scores->avg(), 2) : null,
                'best_score' => $scores->count() ? round($scores->max(), 2) : null,
                'active_days' => $activeDays,
                'study_time_seconds' => (int) ($totals->time_seconds ?? 0),
                'score_trend' => $attempts->sortBy('created_at')
                    ->values()
                    ->take(-10)
                    ->map(fn ($a) => [
                        'attempt_id' => $a->id,
                        'exam_id' => $a->exam_id,
                        'score' => (float) $a->score,
                        'date' => $a->created_at?->toDateString(),
                    ])->all(),
            ], 'Progress overview');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to build progress overview', $e);
        }
    }

    /**
     * GET /progress/blueprint/{departmentId}
     * Blueprint intelligence: coverage, performance, risk and priority per
     * blueprint course, weighted by the official blueprint weights.
     */
    public function blueprint(Request $request, int $departmentId): JsonResponse
    {
        try {
            $userId = $request->user()->id;

            $blueprint = Blueprint::where('department_id', $departmentId)
                ->where('is_active', 1)
                ->orderByDesc('id')
                ->first();

            if (! $blueprint) {
                return $this->notFoundResponse('No blueprint found for this department');
            }

            // All blueprint courses for this blueprint (theme -> course chain).
            $bpCourses = DB::table('blueprint_courses as bc')
                ->join('blueprint_themes as bt', 'bt.id', '=', 'bc.blueprint_theme_id')
                ->where('bt.blueprint_id', $blueprint->id)
                ->get(['bc.id', 'bc.course_id', 'bc.weight_percentage']);

            if ($bpCourses->isEmpty()) {
                return $this->successResponse([
                    'blueprint' => ['id' => $blueprint->id, 'name' => $blueprint->name],
                    'courses' => [],
                    'coverage' => null,
                ]);
            }

            $courseIds = $bpCourses->pluck('course_id')->filter()->unique()->values();

            // Available (approved) questions per course.
            $available = Question::whereIn('course_id', $courseIds)
                ->where('approved', 1)
                ->selectRaw('course_id, COUNT(*) as total')
                ->groupBy('course_id')
                ->pluck('total', 'course_id');

            // Student's answers per course: distinct questions seen + accuracy.
            $perf = DB::table('student_answers as sa')
                ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
                ->join('questions as q', 'q.id', '=', 'sa.question_id')
                ->where('ea.user_id', $userId)
                ->whereIn('q.course_id', $courseIds)
                ->groupBy('q.course_id')
                ->selectRaw('q.course_id,
                    COUNT(*) as answered,
                    SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) as correct,
                    COUNT(DISTINCT sa.question_id) as distinct_questions')
                ->get()
                ->keyBy('course_id');

            $courses = [];
            foreach ($bpCourses as $bp) {
                if (! $bp->course_id) {
                    continue;
                }

                $p = $perf->get($bp->course_id);
                $total = (int) ($available[$bp->course_id] ?? 0);
                $distinct = (int) ($p->distinct_questions ?? 0);
                $answered = (int) ($p->answered ?? 0);
                $accuracy = $this->pct($p->correct ?? 0, $answered);
                $coverage = $total > 0 ? round(min(100, $distinct / $total * 100), 2) : null;

                // Risk: high exam weight + low coverage + low accuracy.
                $weight = (float) $bp->weight_percentage;
                $risk = round($weight * (1 - ($coverage ?? 0) / 100) * (1 - $accuracy / 100), 2);

                $courses[] = [
                    'course_id' => $bp->course_id,
                    'weight' => $weight,
                    'questions_available' => $total,
                    'questions_seen' => $distinct,
                    'answers' => $answered,
                    'accuracy' => $accuracy,
                    'coverage' => $coverage,
                    'performance' => $accuracy,
                    'risk' => $risk,
                ];
            }

            usort($courses, fn ($a, $b) => $b['risk'] <=> $a['risk']);

            // Overall blueprint coverage (weighted by question availability).
            $totalAvail = (int) $available->sum();
            $totalSeen = collect($courses)->sum('questions_seen');

            return $this->successResponse([
                'blueprint' => ['id' => $blueprint->id, 'name' => $blueprint->name],
                'coverage' => $totalAvail > 0 ? round(min(100, $totalSeen / $totalAvail * 100), 2) : null,
                'courses' => $courses,
            ], 'Blueprint intelligence');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to build blueprint intelligence', $e);
        }
    }

    /**
     * GET /practice/mistakes
     * The student's most recent wrong answers as a practice set. Answer
     * keys are stripped (same protection as the exam question endpoint).
     */
    public function mistakes(Request $request): JsonResponse
    {
        try {
            $userId = $request->user()->id;
            $limit = min(100, max(1, (int) $request->query('limit', 50)));

            // Latest wrong answer per question, most recent first.
            $wrongs = DB::table('student_answers as sa')
                ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
                ->where('ea.user_id', $userId)
                ->where('sa.is_correct', 0)
                ->whereNotNull('sa.question_id')
                ->groupBy('sa.question_id')
                ->selectRaw('sa.question_id, MAX(sa.answered_at) as last_wrong_at, COUNT(*) as times_wrong')
                ->orderByDesc('last_wrong_at')
                ->limit($limit)
                ->get();

            if ($wrongs->isEmpty()) {
                return $this->successResponse(['questions' => [], 'total' => 0], 'No mistakes yet');
            }

            $questions = Question::with(['options', 'topic'])
                ->whereIn('id', $wrongs->pluck('question_id'))
                ->get()
                ->keyBy('id');

            $out = $wrongs->map(function ($row) use ($questions) {
                $q = $questions->get($row->question_id);
                if (! $q) {
                    return null;
                }

                return [
                    'question_id' => $q->id,
                    'question_text' => $q->question_text,
                    'question_type' => $q->question_type,
                    'question_image' => $q->question_image,
                    'course_id' => $q->course_id,
                    'topic' => $q->topic ? ['id' => $q->topic->id, 'topic_name' => $q->topic->topic_name] : null,
                    // Answer-key protection: option correctness is never exposed here.
                    'options' => $q->options->map(fn ($o) => [
                        'id' => $o->id,
                        'option_text' => $o->option_text,
                    ])->values()->all(),
                    'times_wrong' => (int) $row->times_wrong,
                    'last_wrong_at' => $row->last_wrong_at,
                ];
            })->filter()->values();

            return $this->successResponse([
                'questions' => $out,
                'total' => $out->count(),
            ], 'Mistake practice set');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to build mistake set', $e);
        }
    }

    /**
     * GET /leaderboard/department/{id}
     * Peer leaderboard scoped to a department, aggregated from completed
     * exam attempts.
     */
    public function departmentLeaderboard(Request $request, int $id): JsonResponse
    {
        return $this->scopedLeaderboard($request, 'dept_id', $id);
    }

    /**
     * GET /leaderboard/university/{id}
     * Peer leaderboard scoped to a university.
     */
    public function universityLeaderboard(Request $request, int $id): JsonResponse
    {
        return $this->scopedLeaderboard($request, 'university_id', $id);
    }

    /**
     * POST /activity/ping
     * Lightweight daily app-open event feeding server-side retention and
     * streak calculations. Reuses user_activity_logs — no new table.
     */
    public function ping(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'app_open',
                'description' => 'App opened (companion ping)',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'metadata' => [
                    'source' => 'android_companion',
                    'app_version' => (string) $request->input('app_version', ''),
                ],
            ]);

            return $this->successResponse([
                'streak' => $this->streak($user->id),
                'pinged_at' => now()->toIso8601String(),
            ], 'Activity recorded');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to record activity', $e);
        }
    }

    // ------------------------------------------------------------------
    // Internal helpers
    // ------------------------------------------------------------------

    private function scopedLeaderboard(Request $request, string $scopeColumn, int $scopeId): JsonResponse
    {
        try {
            $meId = $request->user()->id;

            $rows = DB::table('exam_attempts as ea')
                ->join('users as u', 'u.id', '=', 'ea.user_id')
                ->where("u.{$scopeColumn}", $scopeId)
                ->where('ea.status', 'completed')
                ->whereNotNull('ea.score')
                ->groupBy('u.id', 'u.name')
                ->selectRaw("u.id as user_id, u.name,
                    COUNT(*) as attempts,
                    AVG(ea.score) as avg_score,
                    MAX(ea.score) as best_score,
                    SUM(CASE WHEN ea.score >= COALESCE(ea.pass_mark, 50) THEN 1 ELSE 0 END) as passed_count")
                ->orderByDesc('avg_score')
                ->limit(50)
                ->get();

            $entries = $rows->values()->map(function ($row, $i) use ($meId) {
                return [
                    'rank' => $i + 1,
                    'user_id' => $row->user_id,
                    'name' => $row->name,
                    'is_me' => $row->user_id === $meId,
                    'attempts' => (int) $row->attempts,
                    'avg_score' => round((float) $row->avg_score, 2),
                    'best_score' => round((float) $row->best_score, 2),
                    'passed_count' => (int) $row->passed_count,
                ];
            });

            $myEntry = $entries->firstWhere('is_me');

            return $this->successResponse([
                'entries' => $entries,
                'me' => $myEntry,
            ], 'Leaderboard');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to build leaderboard', $e);
        }
    }

    /** Consecutive-day streak (today or yesterday anchored) from attempt dates. */
    private function streak(int $userId): array
    {
        $dates = ExamAttempt::where('user_id', $userId)
            ->selectRaw('DISTINCT DATE(created_at) as d')
            ->orderByDesc('d')
            ->pluck('d')
            ->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->startOfDay());

        if ($dates->isEmpty()) {
            return ['current' => 0, 'longest' => 0, 'last_active_date' => null];
        }

        $set = $dates->map(fn ($d) => $d->toDateString())->flip();
        $longest = $bestRun = $run = 0;
        $prev = null;
        foreach ($dates->sort()->values() as $date) {
            $run = ($prev !== null && $prev->diffInDays($date) === 1) ? $run + 1 : 1;
            $bestRun = max($bestRun, $run);
            $prev = $date;
        }
        $longest = $bestRun;

        // Current streak: walk back from today (or yesterday if not active today).
        $anchor = $set->has(today()->toDateString()) ? today() : today()->subDay();
        $current = 0;
        $cursor = $anchor->copy();
        while ($set->has($cursor->toDateString())) {
            $current++;
            $cursor->subDay();
        }
        if ($current === 0) {
            $current = 0; // streak broken
        }

        return [
            'current' => $current,
            'longest' => $longest,
            'last_active_date' => $dates->first()->toDateString(),
        ];
    }

    /** Accuracy since a date (answered, correct, percent). */
    private function accuracySince(int $userId, $since): array
    {
        $row = DB::table('student_answers as sa')
            ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
            ->where('ea.user_id', $userId)
            ->where('sa.answered_at', '>=', $since)
            ->selectRaw('COUNT(*) as answered, SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->first();

        return [
            'answered' => (int) ($row->answered ?? 0),
            'accuracy' => $this->pct($row->correct ?? 0, $row->answered ?? 0),
        ];
    }

    /** Weakest course with a minimum sample of answers. */
    private function weakCourse(int $userId): ?array
    {
        $row = DB::table('student_answers as sa')
            ->join('exam_attempts as ea', 'ea.id', '=', 'sa.attempt_id')
            ->join('questions as q', 'q.id', '=', 'sa.question_id')
            ->join('courses as c', 'c.id', '=', 'q.course_id')
            ->where('ea.user_id', $userId)
            ->groupBy('q.course_id', 'c.name')
            ->havingRaw('COUNT(*) >= 5')
            ->selectRaw('q.course_id, c.name as course_name,
                COUNT(*) as answered,
                SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) as correct')
            ->orderByRaw('(SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) / COUNT(*)) ASC')
            ->first();

        if (! $row) {
            return null;
        }

        return [
            'course_id' => $row->course_id,
            'course_name' => $row->course_name,
            'answered' => (int) $row->answered,
            'accuracy' => $this->pct($row->correct, $row->answered),
        ];
    }

    private function pct($correct, $total): float
    {
        $total = (int) $total;
        if ($total <= 0) {
            return 0.0;
        }

        return round(((int) $correct / $total) * 100, 2);
    }
}
