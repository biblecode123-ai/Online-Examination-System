<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blueprint_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->integer('order_index')->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_competencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_area_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('order_index')->default(0);
            $table->timestamps();
        });

        Schema::create('blueprint_question', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blueprint_area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competency_id')->nullable()->constrained('blueprint_competencies')->nullOnDelete();
            $table->decimal('weight', 5, 2)->default(1.00);
            $table->timestamps();

            $table->unique(['question_id', 'blueprint_area_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_question');
        Schema::dropIfExists('blueprint_competencies');
        Schema::dropIfExists('blueprint_areas');
    }
};
