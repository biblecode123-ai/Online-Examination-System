<?php

namespace App\Services\Telegram;

use App\Events\QuestionPublished;
use App\Jobs\SendNewQuestionNotificationJob;
use App\Models\Question;
use App\Models\TelegramQuestionDelivery;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Workflow B: new-question Telegram notifications.
 *
 * Responsibilities:
 *  - resolve a question's department(s) server-side (never client-supplied);
 *  - determine eligible recipients (department match, connected Telegram,
 *    opt-in preference, active account);
 *  - create idempotent delivery ledger rows (DB unique constraint);
 *  - dispatch per-student send jobs.
 *
 * Delivery rows are created in `pending` state even before any send is
 * attempted so that duplicates (event replay, worker restart) are absorbed
 * by the unique constraint, not by timing.
 */
class NewQuestionNotificationService
{
    /**
     * Question -> department(s) via the authoritative curriculum chain:
     * questions.topic_id -> topic.chapter.course, then the course's
     * departments through the course_department pivot (the schema's only
     * course -> department link).
     *
     * @return Collection<int, int> department ids
     */
    public function resolveQuestionDepartmentIds(Question $question): Collection
    {
        $departmentIds = collect();

        if ($question->topic_id) {
            $courseId = DB::table('topics')
                ->join('chapters', 'chapters.id', '=', 'topics.chapter_id')
                ->where('topics.id', $question->topic_id)
                ->value('chapters.course_id');

            if ($courseId) {
                $departmentIds = DB::table('course_department')
                    ->where('course_id', $courseId)
                    ->pluck('department_id');
            }
        }

        return $departmentIds
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->values();
    }

    /**
     * Eligible recipients: current users in the question's department(s) with
     * a connected Telegram delivery target and an explicit opt-in.
     *
     * @param  Collection<int, int>  $departmentIds
     * @return Collection<int, array{user: User, chat_id: string}>
     */
    public function eligibleRecipients(Collection $departmentIds): Collection
    {
        if ($departmentIds->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('users.department_id', $departmentIds)
            ->where('users.is_active', true)
            ->where('users.telegram_new_question_opt_in', true)
            ->where(function ($q) {
                // telegram_chat_id is the notification bot's delivery target;
                // it is captured legitimately through the bot link-code flow.
                $q->whereNotNull('users.telegram_chat_id')
                    ->where('users.telegram_chat_id', '!=', '');
            })
            ->get(['users.id', 'users.telegram_chat_id'])
            ->map(fn (User $u) => ['user' => $u, 'chat_id' => (string) $u->telegram_chat_id]);
    }

    /**
     * Entry point wired to QuestionPublished: resolves departments, creates
     * pending delivery rows (idempotent), and dispatches send jobs.
     */
    public function handlePublishedQuestion(Question $question): void
    {
        $departmentIds = $this->resolveQuestionDepartmentIds($question);

        if ($departmentIds->isEmpty()) {
            Log::info('Telegram new-question notification skipped: no department resolvable', [
                'question_id' => $question->id,
            ]);
            return;
        }

        $recipients = $this->eligibleRecipients($departmentIds);

        if ($recipients->isEmpty()) {
            Log::info('Telegram new-question notification: no eligible recipients', [
                'question_id' => $question->id,
                'department_ids' => $departmentIds->all(),
            ]);
            return;
        }

        $dispatched = 0;
        $alreadyNotified = 0;

        foreach ($recipients as $recipient) {
            // firstOrCreate against the DB unique constraint is the idempotency
            // gate: a replayed event or retried job lands here and finds an
            // existing row instead of re-notifying.
            $delivery = TelegramQuestionDelivery::firstOrCreate(
                [
                    'question_id' => $question->id,
                    'user_id' => $recipient['user']->id,
                    'notification_type' => 'new_question',
                    // Scoped so a student who later switches department and is
                    // re-matched does not collide with a historic row.
                    'department_id' => $departmentIds->contains($recipient['user']->department_id)
                        ? $recipient['user']->department_id
                        : $departmentIds->first(),
                ],
                [
                    'telegram_chat_id' => $recipient['chat_id'],
                    'status' => 'pending',
                ],
            );

            if (! $delivery->wasRecentlyCreated) {
                $alreadyNotified++;
                continue;
            }

            SendNewQuestionNotificationJob::dispatch($delivery);
            $dispatched++;
        }

        Log::info('Telegram new-question notification queued', [
            'question_id' => $question->id,
            'department_ids' => $departmentIds->all(),
            'recipients' => $recipients->count(),
            'dispatched' => $dispatched,
            'already_notified' => $alreadyNotified,
        ]);
    }

    /**
     * Listener entry point. Kept separate from handlePublishedQuestion so the
     * service stays testable without dispatching through the event system.
     */
    public function handleEvent(QuestionPublished $event): void
    {
        $this->handlePublishedQuestion($event->question);
    }
}
