<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Blueprints table – one official blueprint per department
        Schema::create('blueprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')
                ->constrained('departments')
                ->cascadeOnDelete();
            $table->string('name');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
        });

        // Blueprint items – each entry links a course, chapter and question details
        Schema::create('blueprint_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')
                ->constrained('blueprints')
                ->cascadeOnDelete();
            $table->foreignId('course_id')
                ->constrained('courses')
                ->cascadeOnDelete();
            $table->foreignId('chapter_id')
                ->constrained('chapters')
                ->cascadeOnDelete();
            $table->integer('question_count');
            $table->enum('learning_domain', ['cognitive', 'affective', 'psychomotor']);
            $table->decimal('weight_percentage', 5, 2)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Indexes for fast look‑ups
            $table->index(['blueprint_id', 'course_id', 'chapter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_items');
        Schema::dropIfExists('blueprints');
    }
};
