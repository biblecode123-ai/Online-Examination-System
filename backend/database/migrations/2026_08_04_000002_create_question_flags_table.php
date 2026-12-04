<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('flag_type')->default('review'); // review, unclear, incorrect, other
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['attempt_id', 'question_id', 'user_id']);
            $table->index(['user_id', 'attempt_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_flags');
    }
};
