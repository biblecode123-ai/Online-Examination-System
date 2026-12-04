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
        // 1. Prepare questions table for new direct association
        Schema::table('questions', function (Blueprint $table) {
            if (!Schema::hasColumn('questions', 'exam_id')) {
                $table->unsignedBigInteger('exam_id')->nullable()->after('id');
                $table->integer('order_number')->nullable()->default(0)->after('exam_id');
                // Ensure points column exists (it might already from a previous migration)
                if (!Schema::hasColumn('questions', 'points')) {
                    $table->integer('points')->nullable()->default(1)->after('order_number');
                }
                
                $table->foreign('exam_id')->references('id')->on('exams')->onDelete('cascade');
            }
        });

        // 2. Migrate existing data from bridge table to direct columns
        if (Schema::hasTable('exam_questions')) {
            $existingLinks = DB::table('exam_questions')->orderBy('id', 'asc')->get();

            foreach ($existingLinks as $link) {
                // Update the question with the first exam_id it was linked to
                // Since it's now 1-to-many, we can only keep one link.
                DB::table('questions')
                    ->where('id', $link->question_id)
                    ->whereNull('exam_id') // Only update if not already set by another link
                    ->update([
                        'exam_id' => $link->exam_id,
                        'order_number' => $link->order_number ?? 0,
                        'points' => $link->points ?? 1,
                    ]);
            }

            // 3. Drop the now-redundant bridge table
            Schema::dropIfExists('exam_questions');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 1. Recreate bridge table
        Schema::create('exam_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('exam_id');
            $table->unsignedBigInteger('question_id');
            $table->integer('order_number')->default(0);
            $table->integer('points')->default(1);
            $table->timestamps();

            $table->foreign('exam_id')->references('id')->on('exams')->onDelete('cascade');
            $table->foreign('question_id')->references('id')->on('questions')->onDelete('cascade');
        });

        // 2. Export direct links back to bridge table
        $questionsWithExams = DB::table('questions')->whereNotNull('exam_id')->get();
        foreach ($questionsWithExams as $q) {
            DB::table('exam_questions')->insert([
                'exam_id' => $q->exam_id,
                'question_id' => $q->id,
                'order_number' => $q->order_number,
                'points' => $q->points,
            ]);
        }

        // 3. Drop columns from questions
        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['exam_id']);
            $table->dropColumn(['exam_id', 'order_number', 'points']);
        });
    }
};
