<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher-controlled Real Exam lifecycle (additive only).
 *
 * exams gain an optional lifecycle state machine used exclusively by the
 * teacher workflow:
 *   draft → ready → started → completed   (ready → draft allowed pre-start)
 *
 * A NULL lifecycle_status means "not teacher-governed": every legacy exam
 * (Study/Test/Gaming, admin-created, seeders…) keeps its current behavior
 * untouched. Teacher-created REAL exams always carry a non-null value, and
 * new code paths (RealExamService gating, catalogue visibility, teacher API)
 * only branch on this column when it is set.
 *
 * Backfill: existing real-exam-category exams that are active today are
 * marked 'started' so their live sessions continue without interruption;
 * inactive real exams become 'draft'. Everything else stays NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            if (! Schema::hasColumn('exams', 'lifecycle_status')) {
                $table->string('lifecycle_status', 16)->nullable()->after('is_active')->index('exams_lifecycle_status_index');
            }
            if (! Schema::hasColumn('exams', 'started_at')) {
                $table->timestamp('started_at')->nullable()->after('active_until');
            }
            if (! Schema::hasColumn('exams', 'started_by')) {
                $table->unsignedBigInteger('started_by')->nullable()->after('started_at');
            }
            if (! Schema::hasColumn('exams', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('started_by');
            }
        });

        // Backfill existing REAL exams (guarded for legacy test schemas).
        try {
            $categoryHasFlag = Schema::hasColumn('exam_categories', 'is_real_exam');
            $flagClause = $categoryHasFlag ? ' OR c.is_real_exam = 1' : '';

            DB::update(
                "UPDATE exams e
                 INNER JOIN exam_categories c ON c.id = e.category_id
                 SET e.lifecycle_status = CASE WHEN e.is_active = 1 THEN 'started' ELSE 'draft' END
                 WHERE e.deleted_at IS NULL
                   AND e.lifecycle_status IS NULL
                   AND (c.slug = 'real-exam'{$flagClause})"
            );
        } catch (\Throwable $e) {
            // Legacy/hand-rolled schemas (tests) may lack columns; the
            // column itself is what matters there — skip the backfill.
        }
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            foreach (['lifecycle_status', 'started_at', 'started_by', 'completed_at'] as $col) {
                if (Schema::hasColumn('exams', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
