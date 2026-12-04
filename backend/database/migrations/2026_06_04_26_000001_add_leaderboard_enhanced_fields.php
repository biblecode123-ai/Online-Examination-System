<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Adds new fields for the enhanced leaderboard system with daily/weekly/monthly/yearly/lifetime support.
     */
    public function up()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            // Add new fields for enhanced leaderboard tracking
            // Only add if columns don't already exist (check for backward compatibility)
            if (!Schema::hasColumn('leaderboards', 'wrong_answers')) {
                // NOTE: anchored to 'rank' (a column that exists since the
                // original leaderboards create) — 'correct_answers' was added
                // by a now-removed quiz migration, so referencing it breaks
                // migrate:fresh on a clean database. Column order is cosmetic.
                $table->integer('wrong_answers')->default(0)->after('rank');
            }
            if (!Schema::hasColumn('leaderboards', 'skipped_answers')) {
                $table->integer('skipped_answers')->default(0)->after('wrong_answers');
            }
            if (!Schema::hasColumn('leaderboards', 'period_start')) {
                $table->date('period_start')->nullable()->after('skipped_answers');
            }
            if (!Schema::hasColumn('leaderboards', 'period_end')) {
                $table->date('period_end')->nullable()->after('period_start');
            }
            if (!Schema::hasColumn('leaderboards', 'participation_count')) {
                $table->integer('participation_count')->default(1)->after('period_end');
            }
            if (!Schema::hasColumn('leaderboards', 'average_score')) {
                $table->decimal('average_score', 8, 2)->nullable()->after('participation_count');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropColumn([
                'wrong_answers',
                'skipped_answers',
                'period_start',
                'period_end',
                'participation_count',
                'average_score',
            ]);
        });
    }
};
