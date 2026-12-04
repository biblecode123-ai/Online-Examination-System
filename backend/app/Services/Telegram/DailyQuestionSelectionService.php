<?php

namespace App\Services\Telegram;

use App\Models\Question;
use App\Models\TelegramDailyPost;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Selects eligible daily-quiz questions for one department.
 *
 * Department routing follows the authoritative curriculum chain:
 * questions.topic_id -> topics.chapter_id -> chapters.course_id
 *   -> course_department pivot -> departments.
 *
 * Eligibility: questions.approved = true (the publication lifecycle column —
 * the questions table has NO is_active column; the original implementation
 * filtered on it and would have failed at runtime).
 *
 * Duplicate avoidance is recency-scoped (configurable window, default 7
 * days) and query-based: exclusion by join instead of loading every historic
 * post's questions into memory.
 */
class DailyQuestionSelectionService
{
    /** How many days of sent-question history to exclude, per department. */
    protected int $recentDays;

    public function __construct(?int $recentDays = null)
    {
        $this->recentDays = max(1, $recentDays ?? (int) config('services.telegram.daily_quiz_recent_days', 7));
    }

    public function selectQuestions($department, int $count, string $selectionMode = 'blueprint'): Collection
    {
        $cutoff = Carbon::now($department->telegramSetting->timezone ?? config('app.timezone'))
            ->subDays($this->recentDays)
            ->startOfDay();

        // Previously-sent question ids within the recency window (query-based,
        // no collection loading of historic posts).
        $recentlySent = DB::table('telegram_daily_post_questions as tdpq')
            ->join('telegram_daily_posts as tdp', 'tdp.id', '=', 'tdpq.telegram_daily_post_id')
            ->where('tdp.department_id', $department->id)
            ->where('tdp.scheduled_for', '>=', $cutoff)
            ->pluck('tdpq.question_id')
            ->unique();

        // Department scoping via the curriculum chain: question -> topic ->
        // chapter -> course -> course_department pivot -> this department.
        $deptId = $department->id;
        $eligible = Question::query()
            ->select('questions.*')
            ->whereHas('topic.chapter.course.departments', fn ($d) => $d->where('departments.id', $deptId))
            ->where('approved', true)
            ->when($recentlySent->isNotEmpty(), fn ($q) => $q->whereNotIn('questions.id', $recentlySent->all()));

        $questions = $eligible->inRandomOrder()->limit($count)->get();

        // Small-pool fallback: top up with recently-sent questions (oldest
        // sends first) when the fresh pool cannot fill the request.
        if ($questions->count() < $count && $recentlySent->isNotEmpty()) {
            $needed = $count - $questions->count();
            $existing = $questions->pluck('id')->all();

            $fallback = Question::query()
                ->select('questions.*')
                ->whereHas('topic.chapter.course.departments', fn ($d) => $d->where('departments.id', $deptId))
                ->where('approved', true)
                ->whereIn('questions.id', $recentlySent->all())
                ->whereNotIn('questions.id', $existing)
                ->orderBy('updated_at', 'asc')
                ->limit($needed)
                ->get();

            $questions = $questions->merge($fallback);
        }

        if ($questions->isNotEmpty() && $questions->count() < $count) {
            Log::info('Daily quiz: department pool smaller than requested count', [
                'department_id' => $department->id,
                'requested' => $count,
                'selected' => $questions->count(),
            ]);
        }

        return $questions->take($count)->values();
    }
}
