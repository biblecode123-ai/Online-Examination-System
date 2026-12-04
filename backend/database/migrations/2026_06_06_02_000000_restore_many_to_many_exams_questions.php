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
        // 1. Create the pivot table if it doesn't exist
        if (!Schema::hasTable('exam_questions')) {
            Schema::create('exam_questions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->onDelete('cascade');
                $table->foreignId('question_id')->constrained('questions')->onDelete('cascade');
                $table->integer('order_number')->default(0);
                $table->integer('points')->default(1);
                $table->timestamps();
                
                // Add unique constraint to prevent duplicate links
                $table->unique(['exam_id', 'question_id']);
            });
        }

        // 2. Migrate existing data from questions.exam_id to pivot table
        if (Schema::hasColumn('questions', 'exam_id')) {
            $questions = DB::table('questions')
                ->whereNotNull('exam_id')
                ->get(['id', 'exam_id', 'order_number', 'points']);

            foreach ($questions as $q) {
                // Check if the record already exists in pivot to avoid duplicates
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

            // 3. We keep the column for now to avoid breaking existing queries 
            // until all code is updated, or we can drop it if we're confident.
            // The prompt says "A Question belongs to one Topic", it doesn't say 
            // to drop exam_id immediately, but many-to-many implies it should be removed.
            // I'll comment it out for the user to decide or do it in a separate step.
            /*
            Schema::table('questions', function (Blueprint $table) {
                $table->dropForeign(['exam_id']);
                $table->dropColumn(['exam_id', 'order_number']);
            });
            */
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Revert to one-to-many
        if (!Schema::hasColumn('questions', 'exam_id')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->foreignId('exam_id')->nullable()->after('id')->constrained('exams')->onDelete('cascade');
                $table->integer('order_number')->default(0)->after('exam_id');
            });
        }

        if (Schema::hasTable('exam_questions')) {
            $links = DB::table('exam_questions')->get();
            foreach ($links as $link) {
                DB::table('questions')
                    ->where('id', $link->question_id)
                    ->update([
                        'exam_id' => $link->exam_id,
                        'order_number' => $link->order_number,
                    ]);
            }
            Schema::dropIfExists('exam_questions');
        }
    }
};
