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
        Schema::create('section_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('section_id')->constrained('exam_sections')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->integer('order')->default(0);
            $table->timestamps();

            // Unique constraint: a question can appear at most once in a section
            $table->unique(['section_id', 'question_id']);

            // Index for ordering questions within a section
            $table->index(['section_id', 'order']);
        });

        // Add a unique constraint to ensure a question appears at most once in an exam
        // This is enforced at the application level by checking both exam_questions and section_questions
        // We'll add a check constraint or handle this in the model
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('section_questions');
    }
};
