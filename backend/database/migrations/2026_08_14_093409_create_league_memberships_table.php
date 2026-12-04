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
        Schema::create('league_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('league_id')->constrained('leagues')->cascadeOnDelete();
            
            // Membership status
            $table->boolean('is_active')->default(true);
            $table->timestamp('joined_at')->default(now());
            
            // Tracking
            $table->unsignedBigInteger('total_xp_earned')->default(0);
            $table->unsignedInteger('quizzes_completed')->default(0);
            
            $table->timestamps();
            
            // Ensure one membership per user per league
            $table->unique(['user_id', 'league_id'], 'unique_user_league');
            
            // Indexes for performance
            $table->index(['league_id', 'total_xp_earned'], 'idx_league_ranking');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('league_memberships');
    }
};
