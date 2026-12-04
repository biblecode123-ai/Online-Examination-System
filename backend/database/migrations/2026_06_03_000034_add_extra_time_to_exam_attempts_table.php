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
        Schema::table('exam_attempts', function (Blueprint $table) {
            // Add extra_time_used column to track additional time used in study mode
            $table->integer('extra_time_used')->default(0)->after('end_time');

            // Add time_expired column to track if the exam was auto-submitted due to time expiry
            $table->boolean('time_expired')->default(false)->after('extra_time_used');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['extra_time_used', 'time_expired']);
        });
    }
};
