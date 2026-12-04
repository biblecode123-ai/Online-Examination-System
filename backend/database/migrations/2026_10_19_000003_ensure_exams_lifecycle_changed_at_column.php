<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repairs the teacher Real Exam lifecycle.
 *
 * 2026_10_19_000001_add_lifecycle_status_to_exams_table.php guarded the whole
 * column block on `lifecycle_status`, which an earlier migration had already
 * created — so `lifecycle_changed_at` was never added. Every teacher exam
 * creation (and every lifecycle change) therefore failed with
 * "Unknown column 'lifecycle_changed_at' in 'field list'".
 *
 * This migration is idempotent: it only adds the missing column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('exams', 'lifecycle_changed_at')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->timestamp('lifecycle_changed_at')->nullable()->after('lifecycle_status');
            });
        }
    }

    public function down(): void
    {
        // The column is part of the teacher lifecycle contract — it is kept.
    }
};
