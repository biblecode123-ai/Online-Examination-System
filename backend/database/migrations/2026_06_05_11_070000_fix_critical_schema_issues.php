<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function indexExists(string $table, string $indexName): bool
    {
        try {
            $driver = DB::getDriverName();
            if ($driver === 'sqlite') {
                $indexes = DB::select("PRAGMA index_list({$table})");
                foreach ($indexes as $index) {
                    $info = DB::select("PRAGMA index_info(" . $index->name . ")");
                    if (!empty($info)) return true;
                }
                return false;
            }
            return DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName]) !== [];
        } catch (\Exception $e) {
            return false;
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // NOTE: exam_id column is REQUIRED and should NOT be dropped
        // The original code here was incorrect - exam_id is essential for the question-exam relationship

        if ($this->tableExists('questions')) {
            Schema::table('questions', function (Blueprint $table) {
                // Fix cascade delete rule for topic_id if it exists
                if (Schema::hasColumn('questions', 'topic_id')) {
                    try {
                        $table->dropForeign(['topic_id']);
                    } catch (\Exception $e) {
                        // Foreign key might not exist, ignore
                    }
                    $table->foreign('topic_id')
                          ->references('id')
                          ->on('topics')
                          ->onDelete('cascade');
                }
            });
        }

        // Add missing performance indexes (only create if they don't exist)
        if ($this->tableExists('questions')) {
            Schema::table('questions', function (Blueprint $table) {
                if (!$this->indexExists('questions', 'questions_topic_id_index')) {
                    $table->index('topic_id', 'questions_topic_id_index');
                }
                if (!$this->indexExists('questions', 'questions_created_by_index')) {
                    $table->index('created_by', 'questions_created_by_index');
                }
            });
        }

        if ($this->tableExists('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                if (!$this->indexExists('exams', 'exams_created_by_index')) {
                    $table->index('created_by', 'exams_created_by_index');
                }
            });
        }

        if ($this->tableExists('exam_attempts')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                if (!$this->indexExists('exam_attempts', 'exam_attempts_student_id_index')) {
                    $table->index('student_id', 'exam_attempts_student_id_index');
                }
                if (!$this->indexExists('exam_attempts', 'exam_attempts_exam_id_index')) {
                    $table->index('exam_id', 'exam_attempts_exam_id_index');
                }
            });
        }

        if ($this->tableExists('student_answers')) {
            Schema::table('student_answers', function (Blueprint $table) {
                if (!$this->indexExists('student_answers', 'student_answers_attempt_id_index')) {
                    $table->index('attempt_id', 'student_answers_attempt_id_index');
                }
                if (!$this->indexExists('student_answers', 'student_answers_question_id_index')) {
                    $table->index('question_id', 'student_answers_question_id_index');
                }
            });
        }

        if ($this->tableExists('leaderboards')) {
            Schema::table('leaderboards', function (Blueprint $table) {
                if (!$this->indexExists('leaderboards', 'leaderboards_student_id_index')) {
                    $table->index('student_id', 'leaderboards_student_id_index');
                }
                if (!$this->indexExists('leaderboards', 'leaderboards_exam_id_index')) {
                    $table->index('exam_id', 'leaderboards_exam_id_index');
                }
            });
        }

        if ($this->tableExists('exam_questions')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                if (!$this->indexExists('exam_questions', 'exam_questions_exam_id_index')) {
                    $table->index('exam_id', 'exam_questions_exam_id_index');
                }
                $table->index(['exam_id', 'order_number'], 'exam_questions_exam_order_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if ($this->tableExists('questions')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->dropIndex('questions_created_by_index');
                $table->dropIndex('questions_topic_id_index');
            });
        }

        if ($this->tableExists('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropIndex('exams_created_by_index');
            });
        }

        if ($this->tableExists('exam_attempts')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropIndex('exam_attempts_exam_id_index');
                $table->dropIndex('exam_attempts_student_id_index');
            });
        }

        if ($this->tableExists('student_answers')) {
            Schema::table('student_answers', function (Blueprint $table) {
                $table->dropIndex('student_answers_question_id_index');
                $table->dropIndex('student_answers_attempt_id_index');
            });
        }

        if ($this->tableExists('leaderboards')) {
            Schema::table('leaderboards', function (Blueprint $table) {
                $table->dropIndex('leaderboards_exam_id_index');
                $table->dropIndex('leaderboards_student_id_index');
                $table->dropIndex('leaderboard_type');
                $table->dropIndex(['leaderboard_type', 'period_start']);
            });
        }

        if ($this->tableExists('exam_questions')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->dropIndex('exam_questions_exam_order_index');
                $table->dropIndex('exam_questions_exam_id_index');
            });
        }

        if ($this->tableExists('questions')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->dropForeign(['topic_id']);
                $table->foreign('topic_id')
                      ->references('id')
                      ->on('topics')
                      ->onDelete('set null');
            });
        }

        if ($this->tableExists('questions')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->foreignId('exam_id')->constrained('exams')->onDelete('set null');
            });
        }
    }
};
