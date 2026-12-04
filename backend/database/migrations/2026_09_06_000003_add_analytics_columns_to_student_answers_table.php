<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Check if an index exists on a table.
     * Replacement for Schema::hasIndex() which is unavailable in Laravel 9.
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $results = DB::select(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $indexName]
        );

        return count($results) > 0;
    }

    public function up(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            // Time tracking
            if (!Schema::hasColumn('student_answers', 'time_taken_seconds')) {
                $table->unsignedInteger('time_taken_seconds')->nullable()->after('answered_at');
            }

            // Confidence tracking
            if (!Schema::hasColumn('student_answers', 'confidence_level')) {
                $table->unsignedTinyInteger('confidence_level')->nullable()->after('time_taken_seconds');
            }

            // Metadata (JSON for flexible storage)
            if (!Schema::hasColumn('student_answers', 'metadata')) {
                $table->json('metadata')->nullable()->after('confidence_level');
            }

            // Answer change tracking
            if (!Schema::hasColumn('student_answers', 'initial_selected_option_id')) {
                $table->unsignedBigInteger('initial_selected_option_id')->nullable()->after('metadata');
            }

            if (!Schema::hasColumn('student_answers', 'answer_change_count')) {
                $table->unsignedSmallInteger('answer_change_count')->default(0)->after('initial_selected_option_id');
            }

            if (!Schema::hasColumn('student_answers', 'first_answered_at')) {
                $table->timestamp('first_answered_at')->nullable()->after('answer_change_count');
            }

            // Question snapshot for historical accuracy
            if (!Schema::hasColumn('student_answers', 'question_snapshot')) {
                $table->json('question_snapshot')->nullable()->after('first_answered_at');
            }
        });

        // Indexes for performance (outside the column-adding callback to avoid
        // mixing DDL that may partially succeed with column additions)
        if (!$this->indexExists('student_answers', 'idx_student_answers_time_taken')) {
            Schema::table('student_answers', function (Blueprint $table) {
                $table->index('time_taken_seconds', 'idx_student_answers_time_taken');
            });
        }
        if (!$this->indexExists('student_answers', 'idx_student_answers_answered_at')) {
            Schema::table('student_answers', function (Blueprint $table) {
                $table->index('answered_at', 'idx_student_answers_answered_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('student_answers', function (Blueprint $table) {
            if ($this->indexExists('student_answers', 'idx_student_answers_time_taken')) {
                $table->dropIndex('idx_student_answers_time_taken');
            }
            if ($this->indexExists('student_answers', 'idx_student_answers_answered_at')) {
                $table->dropIndex('idx_student_answers_answered_at');
            }
            $table->dropColumn([
                'time_taken_seconds',
                'confidence_level',
                'metadata',
                'initial_selected_option_id',
                'answer_change_count',
                'first_answered_at',
                'question_snapshot',
            ]);
        });
    }
};
