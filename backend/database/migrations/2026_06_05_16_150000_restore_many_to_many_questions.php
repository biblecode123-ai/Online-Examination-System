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
        // 1. Create the exam_questions pivot table if it doesn't exist
        if (!Schema::hasTable('exam_questions')) {
            Schema::create('exam_questions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->onDelete('cascade');
                $table->foreignId('question_id')->constrained('questions')->onDelete('cascade');
                $table->integer('order_number')->default(0);
                $table->integer('points')->default(1);
                $table->timestamps();
            });
        }

        // 2. Migrate data from questions.exam_id back to exam_questions
        if (Schema::hasColumn('questions', 'exam_id')) {
            $questionsWithExams = DB::table('questions')
                ->whereNotNull('exam_id')
                ->get();

            foreach ($questionsWithExams as $q) {
                // Check if the link already exists in the pivot table
                $exists = DB::table('exam_questions')
                    ->where('exam_id', $q->exam_id)
                    ->where('question_id', $q->id)
                    ->exists();

                if (!$exists) {
                    DB::table('exam_questions')->insert([
                        'exam_id' => $q->exam_id,
                        'question_id' => $q->id,
                        'order_number' => $q->order_number ?? 0,
                        'points' => $q->points ?? 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            // 3. Remove the redundant columns from questions table
            Schema::table('questions', function (Blueprint $table) {
                $table->dropForeign(['exam_id']);
                $table->dropColumn(['exam_id', 'order_number']);
            });
        }

        // 4. Implement Cascading Deletes for student_answers and other related data
        Schema::table('student_answers', function (Blueprint $table) {
            // Re-enforce attempt_id cascade if missing
            try {
                // Drop existing if possible (Laravel might not know the exact name, so we use attempt_id_foreign)
                $table->dropForeign(['attempt_id']);
            } catch (\Exception $e) {
                // Constraint might already be missing or named differently
            }
            
            $table->foreign('attempt_id')
                ->references('id')
                ->on('exam_attempts')
                ->onDelete('cascade');
        });

        // 5. Ensure shares_count exists on posts
        if (Schema::hasTable('posts') && !Schema::hasColumn('posts', 'shares_count')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->integer('shares_count')->default(0)->after('status');
                $table->json('share_platforms')->nullable()->after('shares_count');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Re-adding the columns would be complex without knowing which exam was "primary"
        // But for completeness:
        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedBigInteger('exam_id')->nullable()->after('id');
            $table->integer('order_number')->nullable()->default(0)->after('exam_id');
            $table->foreign('exam_id')->references('id')->on('exams')->onDelete('cascade');
        });

        // Migrate first link back to questions table
        $links = DB::table('exam_questions')->orderBy('id', 'asc')->get();
        foreach ($links as $link) {
            DB::table('questions')
                ->where('id', $link->question_id)
                ->whereNull('exam_id')
                ->update([
                    'exam_id' => $link->exam_id,
                    'order_number' => $link->order_number,
                ]);
        }

        Schema::dropIfExists('exam_questions');
    }
};
