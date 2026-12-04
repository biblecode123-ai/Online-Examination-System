<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('xp_awards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            
            // XP source tracking
            $table->string('source_type', 50); // QUESTION_CORRECT, STREAK_MILESTONE, etc.
            $table->unsignedBigInteger('source_id')->nullable(); // question_id, milestone_id, etc.
            
            // Award details
            $table->unsignedBigInteger('xp_amount');
            $table->text('description')->nullable();
            
            // Context
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->foreignId('league_id')->nullable()->constrained('leagues')->nullOnDelete();
            
            // Idempotency - prevent duplicate awards
            $table->string('idempotency_key', 100)->unique();
            
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['user_id', 'created_at'], 'idx_user_xp_timeline');
            $table->index(['source_type', 'source_id'], 'idx_source_lookup');
            $table->index('league_id', 'idx_league_xp');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('xp_awards');
    }
};
