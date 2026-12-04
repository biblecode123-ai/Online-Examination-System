<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adaptive_learning_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('study_plan_task_id')->nullable();
            $table->string('concept');
            $table->text('ai_explanation')->nullable();
            $table->text('simple_explanation')->nullable();
            $table->text('real_life_example')->nullable();
            $table->text('memory_trick')->nullable();
            $table->integer('attempt_number')->default(1);
            $table->decimal('previous_accuracy', 5, 2)->default(0);
            $table->decimal('new_accuracy', 5, 2)->nullable();
            $table->string('difficulty_level')->default('easy');
            $table->boolean('is_mastered')->default(false);
            $table->json('retry_questions')->nullable();
            $table->json('performance_history')->nullable();
            $table->timestamp('explained_at')->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'question_id']);
            $table->index(['student_id', 'is_mastered']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adaptive_learning_sessions');
    }
};
