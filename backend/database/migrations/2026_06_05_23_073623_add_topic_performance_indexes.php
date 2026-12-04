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
        // Add indexes for topic_id, question_id, exam_id performance
        Schema::table('questions', function (Blueprint $table) {
            if (! $this->indexExists('questions', 'questions_topic_id_index')) {
                $table->index('topic_id', 'questions_topic_id_index');
            }
            if (! $this->indexExists('questions', 'questions_exam_id_index')) {
                $table->index('exam_id', 'questions_exam_id_index');
            }
        });

        Schema::table('question_stats', function (Blueprint $table) {
            if (! $this->indexExists('question_stats', 'question_stats_question_id_index')) {
                $table->index('question_id', 'question_stats_question_id_index');
            }
            if (! $this->indexExists('question_stats', 'question_stats_exam_id_index')) {
                $table->index('exam_id', 'question_stats_exam_id_index');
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
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex('questions_topic_id_index');
            $table->dropIndex('questions_exam_id_index');
        });

        Schema::table('question_stats', function (Blueprint $table) {
            $table->dropIndex('question_stats_question_id_index');
            $table->dropIndex('question_stats_exam_id_index');
        });
    }

    /**
     * Check if index exists.
     */
    private function indexExists($table, $indexName)
    {
        $indexes = Schema::getConnection()
            ->getDoctrineSchemaManager()
            ->listTableIndexes($table);

        return isset($indexes[$indexName]);
    }
};
