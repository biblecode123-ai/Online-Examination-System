<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ExamSubmissionService marked attempts `completed` and stamped `end_time`
 * but never wrote `completed_at`, which the performance Trends endpoint
 * (and attempts-by-month / month-streak queries) filter on. Backfill the
 * historical rows so existing students' trend charts fill in; new rows are
 * written by the fixed submission service.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('exam_attempts')
            ->where('status', 'completed')
            ->whereNull('completed_at')
            ->whereNotNull('end_time')
            ->update(['completed_at' => DB::raw('end_time')]);

        // Rows completed with neither timestamp: fall back to updated_at so
        // they still appear in month-based queries instead of vanishing.
        DB::table('exam_attempts')
            ->where('status', 'completed')
            ->whereNull('completed_at')
            ->update(['completed_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        // Data-only backfill — nothing to revert.
    }
};
