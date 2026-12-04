<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `deleted_at` columns required by the SoftDeletes trait on the
     * University-related models (UniversityReview, Campus, TravelRoute,
     * SocialMediaHandle). The University table itself is handled by
     * 2026_08_16_000001_add_deleted_at_to_universities_table.
     *
     * Without these columns every Eloquent query on those models adds
     * `where <table>.deleted_at is null` and fails with SQLSTATE 42S22 —
     * the same class of bug that broke /api/v1/universities (withCount
     * aggregates on reviews/campuses crashed at paginate() time) and the
     * BI dashboard endpoints.
     *
     * Additive and non-destructive: existing rows keep deleted_at = NULL.
     */
    public function up(): void
    {
        $tables = [
            'university_reviews',
            'campuses',
            'travel_routes',
            'social_media_handles',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    $blueprint->timestamp('deleted_at')->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        $tables = [
            'university_reviews',
            'campuses',
            'travel_routes',
            'social_media_handles',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    $blueprint->dropColumn('deleted_at');
                });
            }
        }
    }
};
