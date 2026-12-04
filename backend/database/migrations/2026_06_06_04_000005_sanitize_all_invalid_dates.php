<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Fixes the '0000-00-00 00:00:00' issue across ALL major tables to prevent Carbon crashes.
     *
     * @return void
     */
    public function up()
    {
        $tables = [
            'exams' => ['created_at', 'updated_at', 'quiz_date'],
            'questions' => ['created_at', 'updated_at'],
            'topics' => ['created_at', 'updated_at'],
            'passages' => ['created_at', 'updated_at'],
            'exam_categories' => ['created_at', 'updated_at'],
            'departments' => ['created_at', 'updated_at'],
            'colleges' => ['created_at', 'updated_at'],
            'users' => ['created_at', 'updated_at', 'premium_expires_at'],
            'exam_attempts' => ['created_at', 'updated_at', 'start_time', 'end_time'],
            'student_answers' => ['created_at', 'updated_at'],
            'question_options' => ['created_at', 'updated_at'],
            'scholarships' => ['created_at', 'updated_at', 'deadline'],
            'subscription_payments' => ['created_at', 'updated_at'],
            'subscriptions' => ['created_at', 'updated_at', 'start_date', 'end_date'],
        ];

        foreach ($tables as $table => $columns) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($columns as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    continue;
                }

                // Fix '0000-00-00 00:00:00' or '0000-00-00'
                DB::table($table)
                    ->where($column, '0000-00-00 00:00:00')
                    ->orWhere($column, '0000-00-00')
                    ->update([$column => now()]);
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // No reversal needed for data sanitization
    }
};
