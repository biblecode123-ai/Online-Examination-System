<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restore the `attempt_status` column on `exam_attempts`.
 *
 * The SaaS refactor migration adds this enum (and a later step drops it),
 * which left some environments without the column while the application
 * code (ExamAttemptService, PublicExamService, QuizService, …) still
 * writes `attempt_status => 'active'` on every attempt creation — causing
 * SQLSTATE[42S22] on Start across the exam AND quiz flows.
 *
 * Guarded with hasColumn so it is a no-op where the column already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('exam_attempts', 'attempt_status')) {
            return;
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->enum('attempt_status', ['active', 'completed'])
                ->default('active')
                ->after('current_question_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('exam_attempts', 'attempt_status')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropColumn('attempt_status');
            });
        }
    }
};
