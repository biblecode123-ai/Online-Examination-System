<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            if (!Schema::hasColumn('leaderboards', 'total_points')) {
                $table->integer('total_points')->default(0)->after('average_score');
            }
            if (!Schema::hasColumn('leaderboards', 'points_earned')) {
                $table->integer('points_earned')->default(0)->after('total_points');
            }
        });
    }

    public function down()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropColumn(['total_points', 'points_earned']);
        });
    }
};