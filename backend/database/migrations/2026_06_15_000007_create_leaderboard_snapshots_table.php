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
        Schema::create('leaderboard_snapshots', function (Blueprint $table) {
            $table->id();
            $table->enum('period', ['daily', 'weekly', 'monthly', 'all_time'])->default('all_time');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->integer('points')->default(0);
            $table->integer('rank')->default(0);
            $table->integer('referral_count')->default(0);
            $table->integer('activity_score')->default(0);
            $table->timestamp('period_start')->useCurrent();
            $table->timestamp('period_end')->useCurrent();
            $table->timestamps();
            
            $table->index('period');
            $table->index('user_id');
            $table->index('rank');
            $table->index('period_start');
            $table->index('period_end');
            $table->unique(['period', 'user_id', 'period_start']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leaderboard_snapshots');
    }
};
