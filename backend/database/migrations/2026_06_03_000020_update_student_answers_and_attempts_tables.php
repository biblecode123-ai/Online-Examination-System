<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Add answer_text and selected_option_id to student_answers (only if they don't exist)
        Schema::table('student_answers', function (Blueprint $table) {
            if (!Schema::hasColumn('student_answers', 'selected_option_id')) {
                $table->foreignId('selected_option_id')->nullable()->constrained('question_options')->nullOnDelete();
            }
            if (!Schema::hasColumn('student_answers', 'answer_text')) {
                $table->text('answer_text')->nullable()->after('selected_option');
            }
        });

        // Add status and additional fields to exam_attempts (only if they don't exist)
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_attempts', 'status')) {
                $table->enum('status', ['started', 'in_progress', 'completed', 'expired', 'abandoned'])->default('started')->after('mode');
            }
            if (!Schema::hasColumn('exam_attempts', 'total_questions')) {
                $table->integer('total_questions')->nullable()->after('status');
            }
            if (!Schema::hasColumn('exam_attempts', 'correct_answers')) {
                $table->integer('correct_answers')->nullable()->after('total_questions');
            }
            if (!Schema::hasColumn('exam_attempts', 'wrong_answers')) {
                $table->integer('wrong_answers')->nullable()->after('correct_answers');
            }
            if (!Schema::hasColumn('exam_attempts', 'skipped_answers')) {
                $table->integer('skipped_answers')->nullable()->after('wrong_answers');
            }
            if (!Schema::hasColumn('exam_attempts', 'time_taken')) {
                $table->integer('time_taken')->nullable()->after('skipped_answers');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
        Schema::table('student_answers', function (Blueprint $table) use ($isSqlite) {
            if (! $isSqlite) {
                $table->dropForeign(['selected_option_id']);
            }
            $table->dropColumn(['selected_option_id', 'answer_text']);
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['status', 'total_questions', 'correct_answers', 'wrong_answers', 'skipped_answers', 'time_taken']);
        });
    }
};
