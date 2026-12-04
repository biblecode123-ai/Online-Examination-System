<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('question_visualizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->onDelete('cascade');
            $table->string('concept')->nullable();
            $table->string('learning_objective')->nullable();
            $table->string('visualization_type')->nullable();
            $table->json('visualization_json')->nullable();
            $table->text('image_prompt')->nullable();
            $table->string('image_url')->nullable();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending');
            $table->string('ai_provider')->nullable();
            $table->string('ai_model')->nullable();
            $table->integer('generation_version')->default(1);
            $table->text('error_message')->nullable();
            $table->float('confidence')->nullable();
            $table->json('student_focus')->nullable();
            $table->json('keywords')->nullable();
            $table->integer('generation_time_ms')->nullable();
            $table->timestamps();

            $table->unique('question_id');
            $table->index('status');
            $table->index('visualization_type');
        });
    }

    public function down()
    {
        Schema::dropIfExists('question_visualizations');
    }
};
