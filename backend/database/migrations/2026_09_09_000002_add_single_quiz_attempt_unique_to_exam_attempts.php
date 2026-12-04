<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Defense-in-depth for the single-attempt Quiz policy (spec §4/§34).
 *
 * Normal exams legitimately allow retakes, so a blind UNIQUE on
 * (user_id, exam_id, source) would break them. Instead a stored generated
 * column holds the exam_id only for live quiz-sourced attempts and NULL for
 * everything else; MySQL/MariaDB unique indexes ignore NULLs, so:
 *
 *   - two live quiz attempts for the same (user_id, exam_id) → rejected
 *   - any number of non-quiz attempts per (user_id, exam_id) → allowed
 *   - soft-deleted quiz attempts (deleted_at set) → NULL guard → replaceable
 *
 * The application-level advisory lock in QuizService::start remains the
 * primary mechanism; this constraint is the DB-level backstop against
 * double-clicks, two tabs, and racing requests (spec §34).
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite cannot ALTER TABLE ADD a generated column; tests there keep
        // the application-level guard. The DB-level constraint targets the
        // MySQL/MariaDB production driver.
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        if (Schema::hasColumn('exam_attempts', 'quiz_attempt_guard')) {
            return;
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->unsignedBigInteger('quiz_attempt_guard')
                ->nullable()
                ->storedAs("IF(source = 'quiz' AND deleted_at IS NULL, exam_id, NULL)")
                ->after('source');
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->unique(
                ['user_id', 'quiz_attempt_guard'],
                'exam_attempts_single_quiz_attempt_unique'
            );
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('exam_attempts', 'quiz_attempt_guard')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropUnique('exam_attempts_single_quiz_attempt_unique');
            });
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropColumn('quiz_attempt_guard');
            });
        }
    }
};
