<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add composite indexes for dashboard aggregation queries.
     * 
     * - (user_id, exam_id, created_at): Optimizes queries filtering by user/exam with date ranges
     * - (status, created_at): Optimizes queries filtering by status with date ranges
     *
     * @return void
     */
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            // Composite index for user + exam + created_at (dashboard aggregation)
            $table->index(['user_id', 'exam_id', 'created_at'], 'idx_dashboard_user_exam_created');
            
            // Composite index for status + created_at (dashboard aggregation)
            $table->index(['status', 'created_at'], 'idx_dashboard_status_created');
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
            $table->dropIndex('idx_dashboard_user_exam_created');
            $table->dropIndex('idx_dashboard_status_created');
        });
    }
};
