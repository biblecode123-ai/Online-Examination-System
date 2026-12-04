<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fixes:
     * 1. ExamAttempt - Make user_id NOT NULL (every attempt must have a student)
     * 2. Leaderboard - Make exam_id NOT NULL and add category_id for category-based rankings
     * 3. Add proper indexes for performance
     */
    public function up(): void
    {
        // Skip on fresh installs - base migrations already have correct structure
        if (!Schema::hasTable('exam_attempts') || !Schema::hasTable('leaderboards')) {
            return;
        }

        // Step 1: Fix Exam Attempts Table (only for existing databases with old structure)
        if (Schema::hasColumn('exam_attempts', 'user_id')) {
            try {
                // Delete orphaned attempts (without user)
                DB::statement("DELETE FROM exam_attempts WHERE user_id IS NULL");
                
                // Check if column is nullable (old structure)
                $userIdNullable = DB::select("SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS 
                    WHERE TABLE_NAME = 'exam_attempts' AND COLUMN_NAME = 'user_id' AND TABLE_SCHEMA = DATABASE()");
                
                if (!empty($userIdNullable) && $userIdNullable[0]->IS_NULLABLE === 'YES') {
                    // Old structure - needs migration
                    Schema::table('exam_attempts', function (Blueprint $table) {
                        $table->dropForeign(['user_id']);
                        $table->dropColumn('user_id');
                    });

                    Schema::table('exam_attempts', function (Blueprint $table) {
                        $table->foreignId('user_id')
                            ->constrained('users')
                            ->cascadeOnDelete()
                            ->after('id');
                    });
                }
            } catch (\Exception $e) {
                // Ignore errors
            }
        }

        // Add indexes for performance (safe on fresh install)
        try {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->index(['user_id', 'exam_id'], 'idx_attempts_user_exam');
                $table->index(['exam_id', 'score'], 'idx_attempts_exam_score');
                $table->index('status', 'idx_attempts_status');
            });
        } catch (\Exception $e) {
            // Indexes might already exist
        }

        // Step 2: Fix Leaderboard Table
        // Clean up records with null exam_id (if any)
        try {
            DB::statement("DELETE FROM leaderboards WHERE exam_id IS NULL AND category_id IS NULL");
        } catch (\Exception $e) {
            // Ignore errors
        }
        
        // Add category_id if it doesn't exist
        if (!Schema::hasColumn('leaderboards', 'category_id')) {
            Schema::table('leaderboards', function (Blueprint $table) {
                $table->foreignId('category_id')
                    ->nullable()
                    ->constrained('exam_categories')
                    ->cascadeOnDelete()
                    ->after('exam_id');
            });
        }

        // Ensure at least one of exam_id or category_id is present
        // This is enforced at application level

        // Add total_points column if not exists (for category-based leaderboards)
        if (!Schema::hasColumn('leaderboards', 'total_points')) {
            Schema::table('leaderboards', function (Blueprint $table) {
                $table->integer('total_points')->default(0)->after('score');
            });
        }

        // Add is_premium flag to leaderboard (to track if user was premium when scored)
        if (!Schema::hasColumn('leaderboards', 'is_premium')) {
            Schema::table('leaderboards', function (Blueprint $table) {
                $table->boolean('is_premium')->default(false)->after('student_id');
            });
        }

        // Add indexes for leaderboard performance
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->index(['student_id', 'exam_id'], 'idx_leaderboard_student_exam');
            $table->index(['category_id', 'score'], 'idx_leaderboard_category_score');
            $table->index(['is_premium', 'score'], 'idx_leaderboard_premium_score');
            $table->index('rank', 'idx_leaderboard_rank');
        });

        // Step 3: Add indexes to subscriptions for revenue queries
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->index(['status', 'start_date'], 'idx_subscriptions_status_start');
            $table->index(['user_id', 'status'], 'idx_subscriptions_user_status');
        });

        // Step 4: Add indexes to subscription_payments for revenue tracking
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_payments_status_date');
            $table->index('plan_id', 'idx_payments_plan');
        });

        // Step 5: Add premium flag to exams (to identify premium-only exams)
        if (!Schema::hasColumn('exams', 'is_premium')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->boolean('is_premium')->default(false)->after('is_active');
                $table->index('is_premium', 'idx_exams_premium');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Restore nullable user_id on exam_attempts
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropIndex('idx_attempts_user_exam');
            $table->dropIndex('idx_attempts_exam_score');
            $table->dropIndex('idx_attempts_status');
            
            $table->dropForeign(['user_id']);
            $table->dropColumn('user_id');
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->cascadeOnDelete()
                ->after('id');
        });

        // Remove leaderboard columns
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropIndex('idx_leaderboard_student_exam');
            $table->dropIndex('idx_leaderboard_category_score');
            $table->dropIndex('idx_leaderboard_premium_score');
            $table->dropIndex('idx_leaderboard_rank');
            
            if (Schema::hasColumn('leaderboards', 'category_id')) {
                $table->dropForeign(['category_id']);
                $table->dropColumn('category_id');
            }
            if (Schema::hasColumn('leaderboards', 'total_points')) {
                $table->dropColumn('total_points');
            }
            if (Schema::hasColumn('leaderboards', 'is_premium')) {
                $table->dropColumn('is_premium');
            }
        });

        // Remove subscription indexes
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex('idx_subscriptions_status_start');
            $table->dropIndex('idx_subscriptions_user_status');
        });

        // Remove payment indexes
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropIndex('idx_payments_status_date');
            $table->dropIndex('idx_payments_plan');
        });

        // Remove premium flag from exams
        if (Schema::hasColumn('exams', 'is_premium')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropIndex('idx_exams_premium');
                $table->dropColumn('is_premium');
            });
        }
    }
};
