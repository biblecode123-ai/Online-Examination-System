<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_question_analytics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('exam_attempt_id')->nullable()->constrained('exam_attempts')->nullOnDelete();
            $table->string('selected_option')->nullable();
            $table->string('correct_answer')->nullable();
            $table->boolean('is_correct')->default(false);
            $table->unsignedInteger('time_taken')->default(0);
            $table->boolean('used_hint')->default(false);
            $table->boolean('used_ai')->default(false);
            $table->boolean('bookmarked')->default(false);
            $table->timestamp('attempted_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'question_id', 'exam_attempt_id'], 'sqa_student_question_attempt');
            $table->index('question_id');
            $table->index('student_id');
            $table->index('exam_attempt_id');
            $table->index('is_correct');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_question_analytics');
    }
};
