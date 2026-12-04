<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_mastery_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();

            $table->decimal('overall_mastery', 5, 2)->default(0);
            $table->decimal('quiz_mastery', 5, 2)->default(0);
            $table->decimal('consistency_mastery', 5, 2)->default(0);
            $table->decimal('accuracy_mastery', 5, 2)->default(0);
            $table->decimal('improvement_mastery', 5, 2)->default(0);

            $table->integer('total_quizzes_taken')->default(0);
            $table->integer('total_questions_answered')->default(0);
            $table->integer('total_correct_answers')->default(0);
            $table->integer('total_wrong_answers')->default(0);
            $table->integer('consecutive_days_studied')->default(0);
            $table->integer('longest_streak')->default(0);
            $table->decimal('average_quiz_score', 5, 2)->default(0);
            $table->decimal('previous_mastery', 5, 2)->default(0);

            $table->json('weak_areas')->nullable();
            $table->json('strong_areas')->nullable();
            $table->json('recommendations')->nullable();

            $table->timestamp('calculated_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'course_id', 'topic_id']);
            $table->index(['student_id', 'calculated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_mastery_profiles');
    }
};
