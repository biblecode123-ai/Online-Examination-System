<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Drop duplicate indexes (exact duplicates with same columns, same order).
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            // Drop duplicate: idx_attempts_user_exam is duplicate of exam_attempts_student_exam_index
            $table->dropIndex('idx_attempts_user_exam');
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            // Drop duplicate: exam_attempts_status_index is duplicate of idx_attempts_status
            $table->dropIndex('exam_attempts_status_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            // Drop duplicate: leaderboards_student_id_index is duplicate of IDX_27CC41EA76ED395
            $table->dropIndex('leaderboards_student_id_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            // Drop duplicate: idx_leaderboards_category_id is duplicate of leaderboards_category_id_index
            $table->dropIndex('idx_leaderboards_category_id');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            // Drop duplicate: idx_leaderboards_type is duplicate of leaderboards_type_index
            $table->dropIndex('idx_leaderboards_type');
        });

        Schema::table('student_testimonials', function (Blueprint $table) {
            // Drop duplicate: idx_testimonials_approved_featured is duplicate of student_testimonials_is_approved_is_featured_index
            $table->dropIndex('idx_testimonials_approved_featured');
        });

        Schema::table('student_testimonials', function (Blueprint $table) {
            // Drop duplicate: student_testimonials_is_approved_index is duplicate of student_testimonials_is_featured_index
            $table->dropIndex('student_testimonials_is_approved_index');
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            // Drop duplicate: subscription_payments_status_index is duplicate of idx_payments_status
            $table->dropIndex('subscription_payments_status_index');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            // Drop duplicate: subscriptions_status_index is duplicate of idx_subscriptions_status
            $table->dropIndex('subscriptions_status_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index(['user_id', 'exam_id'], 'idx_attempts_user_exam');
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index('status', 'exam_attempts_status_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index('student_id', 'leaderboards_student_id_index');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index('category_id', 'idx_leaderboards_category_id');
        });

        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index('leaderboard_type', 'idx_leaderboards_type');
        });

        Schema::table('student_testimonials', function (Blueprint $table) {
            $table->index(['is_approved', 'is_featured'], 'idx_testimonials_approved_featured');
        });

        Schema::table('student_testimonials', function (Blueprint $table) {
            $table->index('is_approved', 'student_testimonials_is_approved_index');
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->index('status', 'subscription_payments_status_index');
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index('status', 'subscriptions_status_index');
        });
    }
};
