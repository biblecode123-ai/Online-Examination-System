<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-1: lets a category declare its legacy total_time unit as SECONDS
 * (quiz categories, e.g. 600 = 10 min). Academic categories stay MINUTES.
 */
return new class extends Migration
{
    public function up(): void
    {
        try {
            Schema::table('exam_categories', function (Blueprint $table) {
                if (! Schema::hasColumn('exam_categories', 'time_limit_unit_seconds')) {
                    $table->boolean('time_limit_unit_seconds')->default(false)->after('time_limit_minutes');
                }
            });
        } catch (\Throwable) {
            // already exists — re-run guard for drivers without hasColumn support
        }

        // Legacy quiz categories store total_time as SECONDS (e.g. 600 = 10 min).
        // Preserve that semantics instead of silently turning quizzes into
        // 600-minute marathons.
        DB::table('exam_categories')
            ->whereIn('slug', ['quiz', 'daily-quiz', 'weekly-quiz', 'monthly-quiz'])
            ->where('time_limit_unit_seconds', false)
            ->update(['time_limit_unit_seconds' => true]);
    }

    public function down(): void
    {
        Schema::table('exam_categories', function (Blueprint $table) {
            if (Schema::hasColumn('exam_categories', 'time_limit_unit_seconds')) {
                $table->dropColumn('time_limit_unit_seconds');
            }
        });
    }
};
