<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-league, per-period XP leaderboards, rebuilt from quiz_engine_xp_awards
 * by the quiz-engine:leaderboards command (mirrors the proven
 * quiz_leaderboards + recalculateRanks pattern).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('league_leaderboards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('period_type', ['daily', 'weekly', 'monthly', 'all_time']);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('total_xp')->default(0);
            $table->unsignedInteger('quizzes_completed')->default(0);
            $table->unsignedInteger('rank')->nullable();
            $table->timestamps();

            $table->unique(['league_id', 'user_id', 'period_type', 'period_start'], 'uq_league_user_period');
            $table->index(['league_id', 'period_type', 'period_start', 'total_xp'], 'idx_league_period_xp');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('league_leaderboards');
    }
};
