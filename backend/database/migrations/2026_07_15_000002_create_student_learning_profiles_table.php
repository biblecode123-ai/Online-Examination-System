<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_learning_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_name');
            $table->decimal('mastery_percentage', 5, 2)->default(0);
            $table->decimal('confidence_score', 5, 2)->default(0);
            $table->integer('total_questions_attempted')->default(0);
            $table->integer('total_correct')->default(0);
            $table->integer('total_study_time_minutes')->default(0);
            $table->integer('total_quizzes_taken')->default(0);
            $table->decimal('average_quiz_score', 5, 2)->default(0);
            $table->decimal('average_difficulty_handled', 3, 2)->default(0);
            $table->json('weak_subtopics')->nullable();
            $table->json('strong_subtopics')->nullable();
            $table->json('learning_patterns')->nullable();
            $table->string('proficiency_level')->default('beginner');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('snapshot_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'course_id']);
            $table->index(['student_id', 'mastery_percentage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_learning_profiles');
    }
};
