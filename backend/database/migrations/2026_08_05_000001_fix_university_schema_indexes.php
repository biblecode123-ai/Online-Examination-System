<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_media_handles', function (Blueprint $table) {
            $table->unique(['university_id', 'platform_name']);
        });

        Schema::table('campuses', function (Blueprint $table) {
            $table->index('university_id', 'idx_campuses_university_id');
        });

        Schema::table('travel_routes', function (Blueprint $table) {
            $table->index('university_id', 'idx_travel_routes_university_id');
        });

        Schema::table('social_media_handles', function (Blueprint $table) {
            $table->index('university_id', 'idx_social_media_handles_university_id');
        });

        Schema::table('university_reviews', function (Blueprint $table) {
            $table->index('university_id', 'idx_university_reviews_university_id');
            $table->index('user_id', 'idx_university_reviews_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index('university_id', 'idx_users_university_id');
        });
    }

    public function down(): void
    {
        Schema::table('social_media_handles', function (Blueprint $table) {
            $table->dropUnique(['university_id', 'platform_name']);
            $table->dropIndex('idx_social_media_handles_university_id');
        });

        Schema::table('campuses', function (Blueprint $table) {
            $table->dropIndex('idx_campuses_university_id');
        });

        Schema::table('travel_routes', function (Blueprint $table) {
            $table->dropIndex('idx_travel_routes_university_id');
        });

        Schema::table('university_reviews', function (Blueprint $table) {
            $table->dropIndex('idx_university_reviews_university_id');
            $table->dropIndex('idx_university_reviews_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_university_id');
        });
    }
};
