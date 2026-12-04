<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('study_prescriptions');
        Schema::dropIfExists('student_weakness_snapshots');

        Schema::create('student_weakness_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('analyzed_type', 50); // topic, chapter, course, blueprint_area
            $table->unsignedBigInteger('reference_id');
            $table->string('reference_name', 191)->nullable();
            $table->decimal('score', 5, 2); // 0-100
            $table->string('classification', 50); // strong, average, weak
            $table->integer('total_questions_attempted')->default(0);
            $table->integer('correct_answers')->default(0);
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->index(['user_id', 'analyzed_type']);
            $table->index(['user_id', 'analyzed_type', 'classification'], 'idx_weakness_user_type_class');
        });

        Schema::create('study_prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('overall_score', 5, 2)->nullable();
            $table->json('weak_areas'); // [{type, id, name, score, classification}]
            $table->json('strong_areas'); // same structure
            $table->json('recommended_notes'); // [{study_material_id, title, relevance}]
            $table->json('recommended_questions'); // [{question_id, topic, reason}]
            $table->json('recommended_topics'); // [{topic_id, name, priority}]
            $table->integer('estimated_study_minutes')->default(0);
            $table->string('status')->default('active'); // active, completed, archived
            $table->timestamp('generated_at');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_prescriptions');
        Schema::dropIfExists('student_weakness_snapshots');
    }
};
