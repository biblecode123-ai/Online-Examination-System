<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->string('leaderboard_type')->nullable()->after('time_taken');
            $table->decimal('accuracy_rate', 5, 2)->nullable()->after('leaderboard_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::table('leaderboards', function (Blueprint $table) {
            $table->dropColumn(['leaderboard_type', 'accuracy_rate']);
        });
    }
};
