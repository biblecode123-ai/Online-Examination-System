<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Check if leaderboard table exists (singular) and rename to leaderboards (plural)
        if (Schema::hasTable('leaderboard') && !Schema::hasTable('leaderboards')) {
            Schema::rename('leaderboard', 'leaderboards');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('leaderboards') && !Schema::hasTable('leaderboard')) {
            Schema::rename('leaderboards', 'leaderboard');
        }
    }
};
