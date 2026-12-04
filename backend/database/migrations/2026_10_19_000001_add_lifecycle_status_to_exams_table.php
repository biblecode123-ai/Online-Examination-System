<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Real Exam lifecycle: draft -> ready -> started -> completed,
     * with cancel (ready/started -> cancelled) and archive
     * (completed/cancelled -> archived).
     *
     * Students may only START an exam whose lifecycle_status is 'started';
     * a 'ready' exam is visible/assigned but not yet open (spec: the teacher
     * must change the status to Start).
     *
     * Existing rows are backfilled to 'started' so every live exam keeps
     * working unchanged; NEW teacher-created Real Exams are created as
     * 'ready' and must be explicitly started by the teacher.
     */
    public function up(): void
    {
        // The columns are added independently: the lifecycle_status column was
        // already introduced by an earlier migration, so guarding the whole
        // block on it would silently skip lifecycle_changed_at.
        if (! Schema::hasColumn('exams', 'lifecycle_status')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->string('lifecycle_status', 20)->default('started')->after('is_active')->index();
            });
        }

        if (! Schema::hasColumn('exams', 'lifecycle_changed_at')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->timestamp('lifecycle_changed_at')->nullable()->after('lifecycle_status');
            });
        }

        // Backfill only for clarity/auditability: existing live exams (and all
        // legacy non-real exams, which this gate does not govern) stay open.
        if (Schema::hasColumn('exams', 'lifecycle_status') && Schema::hasColumn('exams', 'lifecycle_changed_at')) {
            DB::table('exams')
                ->whereNull('lifecycle_status')
                ->update([
                    'lifecycle_status' => 'started',
                    'lifecycle_changed_at' => DB::raw('created_at'),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('exams', 'lifecycle_changed_at')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropColumn('lifecycle_changed_at');
            });
        }
    }
};
