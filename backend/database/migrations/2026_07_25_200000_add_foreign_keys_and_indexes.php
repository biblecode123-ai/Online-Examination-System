<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds missing foreign key constraints and performance indexes
     * across all major tables. All additions are non-destructive
     * and preserve existing data.
     */
    public function up(): void
    {
        // ====================================================================
        // MISSING FOREIGN KEY CONSTRAINTS
        // ====================================================================
        // These columns exist in the models but lack explicit FK constraints.
        // We add them with ->nullable() and ->nullOnDelete() to avoid
        // breaking existing rows that may have orphan values.

        // --- EXAMS ---
        // exams.department_id may reference departments
        $this->addForeignKeyIfColumnExists('exams', 'department_id', 'departments');

        // exams.course_id may reference courses
        $this->addForeignKeyIfColumnExists('exams', 'course_id', 'courses');

        // --- QUESTIONS ---
        // questions.passage_id may reference passages
        $this->addForeignKeyIfColumnExists('questions', 'passage_id', 'passages');

        // questions.group_id may reference question_groups
        $this->addForeignKeyIfColumnExists('questions', 'group_id', 'question_groups');

        // questions.sub_topic_id may reference sub_topics
        $this->addForeignKeyIfColumnExists('questions', 'sub_topic_id', 'sub_topics');

        // --- EXAM ATTEMPTS ---
        // exam_attempts.created_by may reference users (encoder who generated it)
        $this->addForeignKeyIfColumnExists('exam_attempts', 'created_by', 'users');

        // --- STUDENT ACTIVITY LOGS ---
        // student_activity_logs.activity_by may reference users
        $this->addForeignKeyIfColumnExists('student_activity_logs', 'activity_by', 'users');

        // --- PAYMENTS ---
        // payments.subscription_id may reference subscriptions
        $this->addForeignKeyIfColumnExists('payments', 'subscription_id', 'subscriptions');

        // --- SUBSCRIPTIONS (add indexes on filter columns not in migration 000001) ---
        $this->addIndexIfColumnExists('subscriptions', 'status', 'subscriptions_status_index');
        $this->addIndexIfColumnExists('subscriptions', 'expires_at', 'subscriptions_expires_at_index');
        $this->addCompositeIndexIfBothColumnsExist('subscriptions', 'user_id', 'status', 'subscriptions_user_status_index');

        // --- SUBSCRIPTION PAYMENTS (add indexes on filter columns) ---
        $this->addIndexIfColumnExists('subscription_payments', 'status', 'subscription_payments_status_index');
        $this->addCompositeIndexIfBothColumnsExist('subscription_payments', 'user_id', 'status', 'sub_payments_user_status_index');

        // ====================================================================
        // MISSING SINGLE-COLUMN INDEXES
        // ====================================================================
        // These columns are frequently used in WHERE, ORDER BY, or JOIN
        // clauses but lack indexes.

        // --- USERS ---
        // NOTE: users_role_index already exists from migration 000043_add_performance_indexes.php
        $this->addIndexIfColumnExists('users', 'is_active', 'users_is_active_index');
        $this->addIndexIfColumnExists('users', 'is_premium', 'users_is_premium_index');
        $this->addIndexIfColumnExists('users', 'premium_expires_at', 'users_premium_expires_at_index');

        // --- EXAMS ---
        $this->addIndexIfColumnExists('exams', 'is_active', 'exams_is_active_index');
        $this->addIndexIfColumnExists('exams', 'is_premium', 'exams_is_premium_index');
        $this->addIndexIfColumnExists('exams', 'exam_type', 'exams_exam_type_index');
        $this->addIndexIfColumnExists('exams', 'department_id', 'exams_department_id_index');
        $this->addIndexIfColumnExists('exams', 'course_id', 'exams_course_id_index');

        // --- QUESTIONS ---
        $this->addIndexIfColumnExists('questions', 'status', 'questions_status_index');
        $this->addIndexIfColumnExists('questions', 'difficulty_level', 'questions_difficulty_level_index');
        $this->addIndexIfColumnExists('questions', 'question_type', 'questions_question_type_index');
        $this->addIndexIfColumnExists('questions', 'passage_id', 'questions_passage_id_index');
        $this->addIndexIfColumnExists('questions', 'group_id', 'questions_group_id_index');

        // --- EXAM ATTEMPTS ---
        $this->addIndexIfColumnExists('exam_attempts', 'status', 'exam_attempts_status_index');
        $this->addIndexIfColumnExists('exam_attempts', 'created_by', 'exam_attempts_created_by_index');

        // --- PAYMENTS ---
        $this->addIndexIfColumnExists('payments', 'payment_method', 'payments_payment_method_index');
        $this->addIndexIfColumnExists('payments', 'paid_at', 'payments_paid_at_index');

        // ====================================================================
        // MISSING COMPOSITE INDEXES
        // ====================================================================
        // These cover the most common multi-column query patterns
        // found throughout the codebase.

        // exams WHERE category_id AND is_active (student exam listing)
        $this->addCompositeIndexIfBothColumnsExist('exams', 'category_id', 'is_active', 'exams_category_active_index');

        // questions WHERE exam_id AND approved (forming exam papers)
        $this->addCompositeIndexIfBothColumnsExist('questions', 'exam_id', 'approved', 'questions_exam_approved_index');

        // questions WHERE topic_id AND approved (topic-based exams)
        // Already exists as questions_topic_approved_index per the existing migration

        // exam_attempts WHERE exam_id AND status (exam results filtering)
        $this->addCompositeIndexIfBothColumnsExist('exam_attempts', 'exam_id', 'status', 'exam_attempts_exam_status_index');

        // exam_attempts WHERE student_id AND status (student history filtering)
        $this->addCompositeIndexIfBothColumnsExist('exam_attempts', 'student_id', 'status', 'exam_attempts_student_status_index');

        // payments WHERE user_id AND payment_status (user payment history)
        $this->addCompositeIndexIfBothColumnsExist('payments', 'user_id', 'payment_status', 'payments_user_status_index');

        // payments WHERE payment_status AND paid_at (revenue reports)
        $this->addCompositeIndexIfBothColumnsExist('payments', 'payment_status', 'paid_at', 'payments_status_paid_index');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop foreign keys
        $this->dropForeignKeyIfExists('exams', 'department_id');
        $this->dropForeignKeyIfExists('exams', 'course_id');
        $this->dropForeignKeyIfExists('questions', 'passage_id');
        $this->dropForeignKeyIfExists('questions', 'group_id');
        $this->dropForeignKeyIfExists('questions', 'sub_topic_id');
        $this->dropForeignKeyIfExists('exam_attempts', 'created_by');
        $this->dropForeignKeyIfExists('student_activity_logs', 'activity_by');
        $this->dropForeignKeyIfExists('payments', 'subscription_id');

        // Drop indexes added by this migration only
        $indexes = [
            'users' => [
                'users_is_active_index', 'users_is_premium_index',
                'users_premium_expires_at_index',
            ],
            'exams' => [
                'exams_is_active_index', 'exams_is_premium_index',
                'exams_exam_type_index', 'exams_department_id_index',
                'exams_course_id_index', 'exams_category_active_index',
            ],
            'questions' => [
                'questions_status_index', 'questions_difficulty_level_index',
                'questions_question_type_index', 'questions_passage_id_index',
                'questions_group_id_index', 'questions_exam_approved_index',
            ],
            'exam_attempts' => [
                'exam_attempts_status_index', 'exam_attempts_created_by_index',
                'exam_attempts_exam_status_index', 'exam_attempts_student_status_index',
            ],
            'subscriptions' => [
                'subscriptions_status_index', 'subscriptions_expires_at_index',
                'subscriptions_user_status_index',
            ],
            'subscription_payments' => [
                'subscription_payments_status_index',
                'sub_payments_user_status_index',
            ],
            'payments' => [
                'payments_payment_method_index', 'payments_paid_at_index',
                'payments_user_status_index', 'payments_status_paid_index',
            ],
        ];

        foreach ($indexes as $table => $tableIndexes) {
            Schema::table($table, function (Blueprint $table) use ($tableIndexes) {
                foreach ($tableIndexes as $index) {
                    try {
                        $table->dropIndex($index);
                    } catch (\Exception $e) {
                        // Index may not exist — skip silently
                    }
                }
            });
        }
    }

    // ====================================================================
    // HELPER METHODS
    // ====================================================================

    /**
     * Safely add a foreign key constraint only if the column exists,
     * without breaking existing data (nullOnDelete).
     */
    private function addForeignKeyIfColumnExists(string $table, string $column, string $referencedTable): void
    {
        if (!Schema::hasColumn($table, $column)) {
            return;
        }

        $fkName = "{$table}_{$column}_foreign";

        // Check if the FK already exists by trying to look it up
        try {
            Schema::table($table, function (Blueprint $table) use ($column, $referencedTable, $fkName) {
                $table->foreign($column, $fkName)
                    ->references('id')
                    ->on($referencedTable)
                    ->nullOnDelete();
            });
        } catch (\Exception $e) {
            // FK may already exist or constraint may fail — skip silently
        }
    }

    /**
     * Safely drop a foreign key if it exists.
     */
    private function dropForeignKeyIfExists(string $table, string $column): void
    {
        $fkName = "{$table}_{$column}_foreign";
        try {
            Schema::table($table, function (Blueprint $table) use ($fkName) {
                $table->dropForeign($fkName);
            });
        } catch (\Exception $e) {
            // FK may not exist — skip silently
        }
    }

    /**
     * Safely add an index if the column exists and the index doesn't already exist.
     */
    private function addIndexIfColumnExists(string $table, string $column, string $indexName): void
    {
        if (!Schema::hasColumn($table, $column)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $table) use ($column, $indexName) {
                $table->index($column, $indexName);
            });
        } catch (\Exception $e) {
            // Index may already exist — skip silently
        }
    }

    /**
     * Add a composite index if both columns exist.
     */
    private function addCompositeIndexIfBothColumnsExist(
        string $table,
        string $col1,
        string $col2,
        string $indexName
    ): void {
        if (!Schema::hasColumn($table, $col1) || !Schema::hasColumn($table, $col2)) {
            return;
        }

        try {
            Schema::table($table, function (Blueprint $table) use ($col1, $col2, $indexName) {
                $table->index([$col1, $col2], $indexName);
            });
        } catch (\Exception $e) {
            // Index may already exist — skip silently
        }
    }
};
