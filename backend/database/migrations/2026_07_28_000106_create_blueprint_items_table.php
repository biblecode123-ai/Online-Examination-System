<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blueprint_items')) {
            return;
        }

        Schema::create('blueprint_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blueprint_id')->constrained('blueprints')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained('chapters')->nullOnDelete();
            $table->integer('question_count')->default(0);
            $table->string('learning_domain')->nullable();
            $table->decimal('weight_percentage', 5, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('blueprint_id');
            $table->index('course_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blueprint_items');
    }
};
