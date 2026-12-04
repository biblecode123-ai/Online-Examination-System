<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * exam_attempts: (user_id, created_at) accelerates per-user history queries:
     *   SELECT * FROM exam_attempts WHERE user_id = ? ORDER BY created_at DESC LIMIT 20
     *   SELECT COUNT(*) FROM exam_attempts WHERE user_id = ? AND created_at BETWEEN ? AND ?
     *
     *   The existing idx_dashboard_user_exam_created (user_id, exam_id, created_at) is
     *   ordered by (user_id → exam_id → created_at), so created_at is only sorted within
     *   each exam_id group. A dedicated (user_id, created_at) index lets MySQL use both
     *   WHERE filter and ORDER BY from the same B-tree, avoiding a filesort.
     *
     * question_stats: (question_id, exam_id) is the reverse of the existing UNIQUE
     *   (exam_id, question_id) key. This pair accelerates queries that filter by
     *   question_id first:
     *     SELECT * FROM question_stats WHERE question_id = ? AND exam_id = ?
     *   Since question_id is typically more selective, leading with it avoids scanning
     *   through every question in the target exam.
     *
     * student_topic_performance: SKIPPED — the unique key
     *   (student_id, topic_id) already exists, which is strictly better than a
     *   non-unique (student_id, topic_id) index.
     */
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'idx_exam_attempts_user_created');
        });

        Schema::table('question_stats', function (Blueprint $table) {
            $table->index(['question_id', 'exam_id'], 'idx_question_stats_question_exam');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropIndex('idx_exam_attempts_user_created');
        });

        Schema::table('question_stats', function (Blueprint $table) {
            $table->dropIndex('idx_question_stats_question_exam');
        });
    }
};
