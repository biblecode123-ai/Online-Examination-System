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
        // 1. Re-add the exam_id and order_number columns to questions table
        if (!Schema::hasColumn('questions', 'exam_id')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->foreignId('exam_id')->nullable()->after('id')->constrained('exams')->onDelete('cascade');
                $table->integer('order_number')->default(0)->after('exam_id');
            });
        }

        // 2. Migrate data back from pivot table if it exists
        if (Schema::hasTable('exam_questions')) {
            $links = DB::table('exam_questions')->orderBy('id', 'asc')->get();
            foreach ($links as $link) {
                // In One-to-Many, we take the FIRST exam associated with the question
                DB::table('questions')
                    ->where('id', $link->question_id)
                    ->whereNull('exam_id')
                    ->update([
                        'exam_id' => $link->exam_id,
                        'order_number' => $link->order_number,
                    ]);
            }

            // 3. Drop the pivot table
            Schema::dropIfExists('exam_questions');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // To reverse, we'd go back to Many-to-Many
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

        if (Schema::hasColumn('questions', 'exam_id')) {
            $questions = DB::table('questions')->whereNotNull('exam_id')->get();
            foreach ($questions as $q) {
                DB::table('exam_questions')->insert([
                    'exam_id' => $q->exam_id,
                    'question_id' => $q->id,
                    'order_number' => $q->order_number ?? 0,
                    'points' => $q->points ?? 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Schema::table('questions', function (Blueprint $table) {
                $table->dropForeign(['exam_id']);
                $table->dropColumn(['exam_id', 'order_number']);
            });
        }
    }
};
