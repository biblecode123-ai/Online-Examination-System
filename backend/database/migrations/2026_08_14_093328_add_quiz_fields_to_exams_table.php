<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Fully guarded: every addition checks first, so a database that already
     * carries some of these columns (partial application, restored backup,
     * hotfix applied by hand) can still run this migration to completion.
     */
    public function up()
    {
        Schema::table('exams', function (Blueprint $table) {
            // Quiz-specific availability period
            if (!Schema::hasColumn('exams', 'active_from')) {
                $table->dateTime('active_from')->nullable()->after('is_premium');
            }
            if (!Schema::hasColumn('exams', 'active_until')) {
                $table->dateTime('active_until')->nullable()->after('active_from');
            }
        });

        // Optional League relationship for Quiz
        Schema::table('exams', function (Blueprint $table) {
            if (!Schema::hasColumn('exams', 'league_id')) {
                $table->foreignId('league_id')->nullable()->after('active_until')->constrained('leagues')->nullOnDelete();
            }
        });

        // Add indexes for performance (create only when both source columns exist)
        if (Schema::hasColumn('exams', 'active_from') && Schema::hasColumn('exams', 'active_until')) {
            if (!collect(DB::select("SHOW INDEX FROM exams WHERE Key_name = 'idx_quiz_availability'"))->count()) {
                Schema::table('exams', function (Blueprint $table) {
                    $table->index(['active_from', 'active_until'], 'idx_quiz_availability');
                });
            }
        }
        if (Schema::hasColumn('exams', 'league_id')) {
            if (!collect(DB::select("SHOW INDEX FROM exams WHERE Key_name = 'idx_quiz_league'"))->count()) {
                Schema::table('exams', function (Blueprint $table) {
                    $table->index('league_id', 'idx_quiz_league');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('exams', function (Blueprint $table) {
            if (Schema::hasColumn('exams', 'league_id')) {
                try {
                    $table->dropForeign(['league_id']);
                } catch (\Throwable $e) {
                    // FK may not exist if the column was added by another path
                }
                $table->dropIndex('idx_quiz_league');
                $table->dropColumn('league_id');
            }
            if (Schema::hasColumn('exams', 'active_from') && Schema::hasColumn('exams', 'active_until')) {
                $table->dropIndex('idx_quiz_availability');
                $table->dropColumn(['active_from', 'active_until']);
            }
        });
    }
};
