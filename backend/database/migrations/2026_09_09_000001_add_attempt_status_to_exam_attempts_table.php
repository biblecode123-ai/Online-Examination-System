<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema drift fix discovered during the Quiz/Exam Builder audit:
 * the legacy attempt pipeline (ExamAttemptController, PublicExamController,
 * PublicExamService, ExamAttemptService, QuizService) writes
 * exam_attempts.attempt_status ('active' / ...) on every attempt creation,
 * and the column is declared in ExamAttempt::$fillable — but no migration
 * ever created it. On a freshly migrated database every attempt start fails
 * with "Unknown column 'attempt_status'".
 *
 * Guarded with hasColumn so environments whose DB was altered by hand
 * (column already present) are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('exam_attempts', 'attempt_status')) {
            return;
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->string('attempt_status')->default('active')->after('status');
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
