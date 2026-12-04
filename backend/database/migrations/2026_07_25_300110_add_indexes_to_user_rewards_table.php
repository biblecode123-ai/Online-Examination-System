<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds composite indexes to optimize the two most common queries:
     * 1. WHERE status = 'active' AND reward_type LIKE 'premium_%' AND end_date > now()
     *    → Used by BI dashboard active_premium_subscribers metric
     * 2. WHERE user_id = ? AND status = 'active' AND end_date > now()
     *    → Used by User::hasActivePremiumReward() and PremiumService
     */
    public function up(): void
    {
        Schema::table('user_rewards', function (Blueprint $table) {
            // Composite index for the BI dashboard metric query:
            //   WHERE status = 'active'
            //     AND reward_type LIKE 'premium_%'
            //     AND end_date > now()
            $table->index(['status', 'reward_type', 'end_date'], 'user_rewards_status_reward_end_idx');

            // Composite index for user-specific premium checks:
            //   WHERE user_id = ?
            //     AND status = 'active'
            //     AND end_date > now()
            $table->index(['user_id', 'status', 'end_date'], 'user_rewards_user_status_end_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_rewards', function (Blueprint $table) {
            $table->dropIndex('user_rewards_status_reward_end_idx');
            $table->dropIndex('user_rewards_user_status_end_idx');
        });
    }
};
