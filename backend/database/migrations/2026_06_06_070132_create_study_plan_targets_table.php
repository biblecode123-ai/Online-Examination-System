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
        Schema::create('study_plan_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_plan_id')->constrained()->onDelete('cascade');
            $table->string('target_type')->index(); // course, chapter, topic
            
            $table->foreignId('course_id')->nullable()->constrained()->onDelete('cascade');
            $table->foreignId('chapter_id')->nullable()->constrained()->onDelete('cascade');
            $table->foreignId('topic_id')->nullable()->constrained()->onDelete('cascade');
            // Assuming sub_topic_id is another topic or a specific model, we'll use topic_id for now or add sub_topic_id if it exists. 
            // The prompt said: "sub_topic_id nullable". I'll add it, assuming it references topics or a separate sub_topics table.
            $table->unsignedBigInteger('sub_topic_id')->nullable()->index();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('study_plan_targets');
    }
};
