<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds foreign key constraints that were found missing during the production audit.
     * These ensure referential integrity across the database.
     */
    public function up(): void
    {
        // Questions table -> users (created_by)
        if (Schema::hasTable('questions') && Schema::hasColumn('questions', 'created_by')) {
            Schema::table('questions', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('questions');
                if (!in_array('questions_created_by_foreign', $foreignKeys)) {
                    $table->foreign('created_by', 'questions_created_by_foreign')
                        ->references('id')->on('users')
                        ->onDelete('set null')
                        ->onUpdate('cascade');
                }
            });
        }

        // Exam attempts -> users
        if (Schema::hasTable('exam_attempts') && Schema::hasColumn('exam_attempts', 'user_id')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('exam_attempts');
                if (!in_array('exam_attempts_user_id_foreign', $foreignKeys)) {
                    $table->foreign('user_id', 'exam_attempts_user_id_foreign')
                        ->references('id')->on('users')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Exam attempts -> exams
        if (Schema::hasTable('exam_attempts') && Schema::hasColumn('exam_attempts', 'exam_id')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('exam_attempts');
                if (!in_array('exam_attempts_exam_id_foreign', $foreignKeys)) {
                    $table->foreign('exam_id', 'exam_attempts_exam_id_foreign')
                        ->references('id')->on('exams')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Student answers -> exam_attempts
        if (Schema::hasTable('student_answers') && Schema::hasColumn('student_answers', 'exam_attempt_id')) {
            Schema::table('student_answers', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('student_answers');
                if (!in_array('student_answers_exam_attempt_id_foreign', $foreignKeys)) {
                    $table->foreign('exam_attempt_id', 'student_answers_exam_attempt_id_foreign')
                        ->references('id')->on('exam_attempts')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Student answers -> questions
        if (Schema::hasTable('student_answers') && Schema::hasColumn('student_answers', 'question_id')) {
            Schema::table('student_answers', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('student_answers');
                if (!in_array('student_answers_question_id_foreign', $foreignKeys)) {
                    $table->foreign('question_id', 'student_answers_question_id_foreign')
                        ->references('id')->on('questions')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Study plans -> users
        if (Schema::hasTable('study_plans') && Schema::hasColumn('study_plans', 'user_id')) {
            Schema::table('study_plans', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('study_plans');
                if (!in_array('study_plans_user_id_foreign', $foreignKeys)) {
                    $table->foreign('user_id', 'study_plans_user_id_foreign')
                        ->references('id')->on('users')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Study plan targets -> study_plans
        if (Schema::hasTable('study_plan_targets') && Schema::hasColumn('study_plan_targets', 'study_plan_id')) {
            Schema::table('study_plan_targets', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('study_plan_targets');
                if (!in_array('study_plan_targets_study_plan_id_foreign', $foreignKeys)) {
                    $table->foreign('study_plan_id', 'study_plan_targets_study_plan_id_foreign')
                        ->references('id')->on('study_plans')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Subscriptions -> users
        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'user_id')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('subscriptions');
                if (!in_array('subscriptions_user_id_foreign', $foreignKeys)) {
                    $table->foreign('user_id', 'subscriptions_user_id_foreign')
                        ->references('id')->on('users')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Subscriptions -> plans
        if (Schema::hasTable('subscriptions') && Schema::hasColumn('subscriptions', 'plan_id')) {
            Schema::table('subscriptions', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('subscriptions');
                if (!in_array('subscriptions_plan_id_foreign', $foreignKeys)) {
                    $table->foreign('plan_id', 'subscriptions_plan_id_foreign')
                        ->references('id')->on('plans')
                        ->onDelete('restrict')
                        ->onUpdate('cascade');
                }
            });
        }

        // Subscription payments -> users
        if (Schema::hasTable('subscription_payments') && Schema::hasColumn('subscription_payments', 'user_id')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('subscription_payments');
                if (!in_array('subscription_payments_user_id_foreign', $foreignKeys)) {
                    $table->foreign('user_id', 'subscription_payments_user_id_foreign')
                        ->references('id')->on('users')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }

        // Study plan tasks -> study_plans
        if (Schema::hasTable('study_plan_tasks') && Schema::hasColumn('study_plan_tasks', 'study_plan_id')) {
            Schema::table('study_plan_tasks', function (Blueprint $table) {
                $foreignKeys = $this->getForeignKeys('study_plan_tasks');
                if (!in_array('study_plan_tasks_study_plan_id_foreign', $foreignKeys)) {
                    $table->foreign('study_plan_id', 'study_plan_tasks_study_plan_id_foreign')
                        ->references('id')->on('study_plans')
                        ->onDelete('cascade')
                        ->onUpdate('cascade');
                }
            });
        }
    }

    /**
     * Reverse the migrations - drop all added foreign keys.
     */
    public function down(): void
    {
        $foreignKeys = [
            'questions' => 'questions_created_by_foreign',
            'exam_attempts' => ['exam_attempts_user_id_foreign', 'exam_attempts_exam_id_foreign'],
            'student_answers' => ['student_answers_exam_attempt_id_foreign', 'student_answers_question_id_foreign'],
            'study_plans' => 'study_plans_user_id_foreign',
            'study_plan_targets' => 'study_plan_targets_study_plan_id_foreign',
            'subscriptions' => ['subscriptions_user_id_foreign', 'subscriptions_plan_id_foreign'],
            'subscription_payments' => 'subscription_payments_user_id_foreign',
            'study_plan_tasks' => 'study_plan_tasks_study_plan_id_foreign',
        ];

        foreach ($foreignKeys as $table => $constraints) {
            if (Schema::hasTable($table)) {
                Schema::table($table, function (Blueprint $table) use ($constraints) {
                    $constraints = is_array($constraints) ? $constraints : [$constraints];
                    foreach ($constraints as $constraint) {
                        $table->dropForeign($constraint);
                    }
                });
            }
        }
    }

    /**
     * Get existing foreign keys for a table.
     */
    protected function getForeignKeys(string $table): array
    {
        try {
            $connection = Schema::getConnection();
            $schema = $connection->getDoctrineSchemaManager();
            $foreignKeys = $schema->listTableForeignKeys($table);
            return array_map(fn ($fk) => $fk->getName(), $foreignKeys);
        } catch (\Exception $e) {
            // Doctrine may not be available, return empty
            return [];
        }
    }
};
