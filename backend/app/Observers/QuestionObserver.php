<?php

namespace App\Observers;

use App\Models\Question;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QuestionObserver
{
    /**
     * Cached answer to "does this database still carry questions.exam_id?".
     * The canonical schema is pivot-only (2026_06_20_133838 dropped the column),
     * but some environments may still carry it.exam questions are ALWAYS linked
     * through the exam_questions pivot; the column, when it exists, is kept in
     * sync as a legacy mirror.
     */
    private static ?bool $hasExamIdColumn = null;

    /**
     * exam_id values stashed in `creating` for models on pivot-only schemas,
     * keyed by object id, consumed in `created`.
     */
    private static array $pendingExamIds = [];

    private static function hasExamIdColumn(): bool
    {
        if (self::$hasExamIdColumn === null) {
            self::$hasExamIdColumn = Schema::hasColumn('questions', 'exam_id');
        }

        return self::$hasExamIdColumn;
    }

    /**
     * Attach the question to its exam through the exam_questions pivot
     * (the authoritative link used by Exam::questions()).
     */
    private static function syncPivot(Question $question, ?int $legacyExamId = null): void
    {
        $examId = $question->exam_id ?? $legacyExamId;
        if (empty($examId)) {
            return;
        }

        DB::table('exam_questions')->updateOrInsert(
            ['exam_id' => $examId, 'question_id' => $question->id],
            ['order_number' => $question->order_number ?? 0, 'points' => $question->points ?? 1]
        );
    }

    /**
     * Handle the Question "creating" event.
     */
    public function creating(Question $question): void
    {
        if ($question->topic_id && !Topic::where('id', $question->topic_id)->exists()) {
            throw ValidationException::withMessages([
                'topic_id' => 'The specified topic does not exist.',
            ]);
        }

        // On the canonical pivot-only schema, exam_id sent by clients has no
        // column to land in. Stash it for the created hook, which writes the
        // pivot, and remove it from the attributes so the INSERT does not fail.
        if (!self::hasExamIdColumn() && array_key_exists('exam_id', $question->getAttributes())) {
            $raw = $question->getAttributes()['exam_id'];
            if (!empty($raw)) {
                self::$pendingExamIds[spl_object_id($question)] = (int) $raw;
            }
            unset($question->exam_id);
        }

        Log::info("Creating question for exam {$question->exam_id}, topic {$question->topic_id}");
    }

    /**
     * Handle the Question "created" event.
     * Links the question to its exam through the exam_questions pivot — the
     * authoritative relationship read by Exam::questions(). Without this, a
     * question created with an exam_id is invisible on /admin/exams/{id}/questions.
     */
    public function created(Question $question): void
    {
        try {
            $stashed = self::$pendingExamIds[spl_object_id($question)] ?? null;
            unset(self::$pendingExamIds[spl_object_id($question)]);
            self::syncPivot($question, $stashed);
        } catch (\Throwable $e) {
            // Never block question creation on pivot sync.
            Log::warning("Pivot sync failed for question {$question->id}: ".$e->getMessage());
        }

        Log::info("Question {$question->id} created successfully in topic {$question->topic_id}, exam {$question->exam_id}");

        // A question created directly in the published state counts as a first
        // publication (Workflow B trigger). Notification failures must never
        // break question creation (sync-queue dev setups run listeners inline).
        if ($question->approved) {
            try {
                event(new \App\Events\QuestionPublished($question));
            } catch (\Throwable $e) {
                Log::error("QuestionPublished handling failed for question {$question->id}: ".$e->getMessage());
            }
        }
    }

    /**
     * Handle the Question "updating" event.
     * Validates that question relationships cannot be removed.
     */
    public function updating(Question $question): void
    {
        // Prevent removing exam association (only meaningful when the column exists)
        if (self::hasExamIdColumn() && empty($question->exam_id) && $question->getOriginal('exam_id')) {
            throw ValidationException::withMessages([
                'exam_id' => 'Cannot remove exam association from a question.',
            ]);
        }

        // Prevent removing topic_id
        if (empty($question->topic_id) && $question->getOriginal('topic_id')) {
            throw ValidationException::withMessages([
                'topic_id' => 'Cannot remove topic association from a question.',
            ]);
        }
    }

    /**
     * Handle the Question "updated" event.
     * Re-syncs the exam_questions pivot when a question moves between exams,
     * so the old exam no longer lists it and the new exam does.
     */
    public function updated(Question $question): void
    {
        // First publication only: approved flips false -> true. Ordinary edits
        // (text, options, order, explanation) never fire the notification.
        // Wrapped so notification failures never break question updates.
        if ($question->wasChanged('approved')
            && $question->approved
            && ! $question->getOriginal('approved')) {
            try {
                event(new \App\Events\QuestionPublished($question));
            } catch (\Throwable $e) {
                Log::error("QuestionPublished handling failed for question {$question->id}: ".$e->getMessage());
            }
        }

        if (! $question->wasChanged('exam_id') && ! $question->wasChanged('order_number') && ! $question->wasChanged('points')) {
            return;
        }

        try {
            $originalExamId = self::hasExamIdColumn() ? $question->getOriginal('exam_id') : null;

            // Detach from the previous exam on a move (column-based detection)
            if (! empty($originalExamId) && $originalExamId != $question->exam_id) {
                DB::table('exam_questions')
                    ->where('question_id', $question->id)
                    ->where('exam_id', $originalExamId)
                    ->delete();
            }

            self::syncPivot($question);
        } catch (\Throwable $e) {
            Log::warning("Pivot re-sync failed for question {$question->id}: ".$e->getMessage());
        }
    }

    /**
     * Handle the Question "deleting" event.
     * Validates business rules before allowing deletion.
     */
    public function deleting(Question $question): void
    {
        //
    }
}
