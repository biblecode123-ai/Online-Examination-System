<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('study_task_completion_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_plan_task_id')->constrained()->cascadeOnDelete();
            
            // Requirement type
            $table->enum('requirement_type', [
                'read_notes',
                'open_material',
                'minimum_time',
                'complete_questions',
                'complete_quiz',
                'view_video',
                'review_materials'
            ])->default('read_notes');
            
            // Requirement value (e.g., minimum time in minutes, number of questions)
            $table->string('requirement_value')->nullable();
            
            // Completion status
            $table->boolean('is_completed')->default(false);
            $table->timestamp('completed_at')->nullable();
            
            // Metadata
            $table->json('metadata')->nullable();

            // Indexes
            $table->index(['study_plan_task_id', 'requirement_type'], 'task_req_type_idx');
            $table->index('is_completed', 'is_completed_idx');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('study_task_completion_requirements');
    }
};
