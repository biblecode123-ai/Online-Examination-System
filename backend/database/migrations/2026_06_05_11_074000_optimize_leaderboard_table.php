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
        if (Schema::hasTable('leaderboard')) {
            Schema::table('leaderboard', function (Blueprint $table) {
                // Remove calculated fields - will be computed on-the-fly
                $table->dropColumn(['accuracy_rate', 'average_score']);
            });
        }

        if (Schema::hasTable('leaderboard')) {
            Schema::table('leaderboard', function (Blueprint $table) {
                // Add composite indexes for performance
                $table->index(['leaderboard_type', 'period_start']);
                $table->index(['student_id', 'leaderboard_type']);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasTable('leaderboard')) {
            Schema::table('leaderboard', function (Blueprint $table) {
                $table->dropIndex(['leaderboard_type', 'period_start']);
                $table->dropIndex(['student_id', 'leaderboard_type']);
            });
        }

        if (Schema::hasTable('leaderboard')) {
            Schema::table('leaderboard', function (Blueprint $table) {
                $table->decimal('accuracy_rate', 5, 2)->nullable();
                $table->decimal('average_score', 5, 2)->nullable();
            });
        }
    }
};
