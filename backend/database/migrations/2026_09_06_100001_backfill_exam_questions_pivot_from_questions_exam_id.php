<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill the exam_questions pivot for questions created through
 * QuestionController::store() / storeMultiple(), which used to set only
 * questions.exam_id without inserting the pivot row. Those questions existed
 * but never appeared on /admin/exams/{id}/questions because Exam::questions()
 * reads the belongsToMany pivot.
 *
 * Idempotent: updateOrInsert, so re-running is safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exam_questions') || ! Schema::hasTable('questions')) {
            return;
        }

        // Only meaningful on databases that still carry the legacy
        // questions.exam_id column. On the canonical pivot-only schema
        // (2026_06_20_133838 removed it) there is nothing to backfill.
        if (! Schema::hasColumn('questions', 'exam_id')) {
            return;
        }

        $orphans = DB::table('questions')
            ->whereNotNull('exam_id')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('exam_questions')
                    ->whereColumn('exam_questions.question_id', 'questions.id')
                    ->whereColumn('exam_questions.exam_id', 'questions.exam_id');
            })
            ->get(['id', 'exam_id', 'order_number', 'points']);

        foreach ($orphans as $q) {
            DB::table('exam_questions')->updateOrInsert(
                ['exam_id' => $q->exam_id, 'question_id' => $q->id],
                [
                    'order_number' => $q->order_number,
                    'points' => $q->points ?? 1,
                ]
            );
        }
    }

    public function down(): void
    {
        // Cannot distinguish backfilled rows from legitimately attached ones
        // after the fact — intentionally a no-op. The forward migration is
        // idempotent and purely additive; re-running it is the rollback-safe path.
    }
};
