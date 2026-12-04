<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Rename tables
        if (Schema::hasTable('exam_students') && !Schema::hasTable('user_exams')) {
            Schema::rename('exam_students', 'user_exams');
        }

        if (Schema::hasTable('question_statistics') && !Schema::hasTable('question_stats')) {
            Schema::rename('question_statistics', 'question_stats');
        }

        // 2. Handle orphaned data (if any)
        // We only need placeholders if there are actually orphaned questions in the table
        $hasOrphans = DB::table('questions')->whereNull('topic_id')->orWhereNull('exam_id')->exists();

        if ($hasOrphans) {
            Schema::disableForeignKeyConstraints();

            $defaultTopicId = DB::table('topics')->value('id');
            if (!$defaultTopicId) {
                $defaultTopicId = DB::table('topics')->insertGetId([
                    'topic_name' => 'General',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $defaultExamId = DB::table('exams')->value('id');
            if (!$defaultExamId) {
                $defaultExamId = DB::table('exams')->insertGetId([
                    'exam_title' => 'General Placement Exam',
                    'category_id' => DB::table('exam_categories')->value('id') ?? 1,
                    'created_by' => DB::table('users')->where('role', 'admin')->value('id') ?? 1,
                    'total_time' => 60,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Assign orphaned questions/attempts to real IDs before enforcing NOT NULL
            DB::table('questions')->whereNull('topic_id')->update(['topic_id' => $defaultTopicId]);
            DB::table('questions')->whereNull('exam_id')->update(['exam_id' => $defaultExamId]);

            Schema::enableForeignKeyConstraints();
        }

        // 3. User-Exams Pivot Refinement
        if (Schema::hasColumn('user_exams', 'student_id')) {
            Schema::table('user_exams', function (Blueprint $table) {
                $table->renameColumn('student_id', 'user_id');
            });
        }

        $isMysql = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql';

        Schema::table('user_exams', function (Blueprint $table) use ($isMysql) {
            if (Schema::hasColumn('user_exams', 'user_id')) {
                if ($isMysql) {
                    // Use raw SQL on MySQL to avoid Doctrine DBAL enum type issues
                    \DB::statement("ALTER TABLE user_exams MODIFY COLUMN user_id BIGINT UNSIGNED NOT NULL");
                } else {
                    $table->unsignedBigInteger('user_id')->nullable(false)->change();
                }
            }
            if (Schema::hasColumn('user_exams', 'exam_id')) {
                if ($isMysql) {
                    \DB::statement("ALTER TABLE user_exams MODIFY COLUMN exam_id BIGINT UNSIGNED NOT NULL");
                } else {
                    $table->unsignedBigInteger('exam_id')->nullable(false)->change();
                }
            }
        });

        // 4. Exam Attempts Refinement
        if (Schema::hasColumn('exam_attempts', 'student_id')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->renameColumn('student_id', 'user_id');
            });
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            // Ensure timestamps if missing
            if (!Schema::hasColumn('exam_attempts', 'created_at')) {
                $table->timestamps();
            }
        });
        if (Schema::hasColumn('exam_attempts', 'user_id')) {
            if ($isMysql) {
                \DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN user_id BIGINT UNSIGNED NOT NULL");
            } else {
                Schema::table('exam_attempts', function (Blueprint $table) {
                    $table->unsignedBigInteger('user_id')->nullable(false)->change();
                });
            }
        }
        if (Schema::hasColumn('exam_attempts', 'exam_id')) {
            if ($isMysql) {
                \DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN exam_id BIGINT UNSIGNED NOT NULL");
            } else {
                Schema::table('exam_attempts', function (Blueprint $table) {
                    $table->unsignedBigInteger('exam_id')->nullable(false)->change();
                });
            }
        }

        // 5. Question Stats Refinement
        Schema::table('question_stats', function (Blueprint $table) {
            if (!Schema::hasColumn('question_stats', 'average_score')) {
                $table->decimal('average_score', 5, 2)->default(0)->after('skipped_answers');
            }
        });

        // Recalculate average_score from correct_answers if they exist (separate step)
        DB::table('question_stats')->where('total_attempts', '>', 0)->update([
            'average_score' => DB::raw('(correct_answers / total_attempts) * 100')
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('question_stats', function (Blueprint $table) {
            $table->dropColumn('average_score');
        });

        if (Schema::hasTable('question_stats')) {
            Schema::rename('question_stats', 'question_statistics');
        }

        Schema::table('exam_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('exam_attempts', 'user_id')) {
                $table->renameColumn('user_id', 'student_id');
            }
        });

        Schema::table('user_exams', function (Blueprint $table) {
            if (Schema::hasColumn('user_exams', 'user_id')) {
                $table->renameColumn('user_id', 'student_id');
            }
        });

        if (Schema::hasTable('user_exams')) {
            Schema::rename('user_exams', 'exam_students');
        }
    }
};
