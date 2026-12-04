<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tables that need soft deletes.
     */
    protected $tables = [
        'ads',
        'ad_media',
        'blank_answers',
        'essay_answers',
        'exam_categories',
        'exam_questions',
        'feature_settings',
        'feedback',
        'job_preferences',
        'matching_pairs',
        'milestones',
        'option_statistics',
        'payments',
        'payment_settings',
        'plans',
        'posts',
        'post_comments',
        'post_likes',
        'post_media',
        'questions',
        'question_images',
        'question_options',
        'question_statistics',
        'scholarships',
        'scholarship_images',
        'scholarship_types',
        'showcased_students',
        'student_answers',
        'student_exam_preferences',
        'student_scholarship_preferences',
        'subscriptions',
        'subscription_payments',
        'system_settings',
        'tags',
        'topics',
        'tutor_grades',
        'tutor_messages',
        'tutor_profiles',
        'users',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $table) {
                    $table->softDeletes();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $table) {
                    $table->dropSoftDeletes();
                });
            }
        }
    }
};
