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
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->integer('time_limit_minutes')->nullable()->after('description')->comment('Time limit in minutes for quiz categories');
            $table->boolean('has_countdown')->default(false)->after('time_limit_minutes')->comment('Whether to show countdown timer');
            $table->string('countdown_type')->nullable()->after('has_countdown')->comment('Type: daily, weekly, monthly');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('exam_categories', function (Blueprint $table) {
            $table->dropColumn(['time_limit_minutes', 'has_countdown', 'countdown_type']);
        });
    }
};
