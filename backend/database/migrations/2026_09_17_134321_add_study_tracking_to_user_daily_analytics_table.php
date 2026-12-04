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
        if (!Schema::hasTable('user_daily_analytics')) {
            Schema::create('user_daily_analytics', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('date');
                $table->integer('active_study_seconds')->default(0);
                $table->integer('reading_sessions_count')->default(0);
                $table->integer('short_notes_started')->default(0);
                $table->integer('short_notes_completed')->default(0);
                $table->timestamps();
            });
        } else {
            Schema::table('user_daily_analytics', function (Blueprint $table) {
                $table->integer('active_study_seconds')->default(0);
                $table->integer('reading_sessions_count')->default(0);
                $table->integer('short_notes_started')->default(0);
                $table->integer('short_notes_completed')->default(0);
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
        Schema::table('user_daily_analytics', function (Blueprint $table) {
            $table->dropColumn(['active_study_seconds', 'reading_sessions_count', 'short_notes_started', 'short_notes_completed']);
        });
    }
};
