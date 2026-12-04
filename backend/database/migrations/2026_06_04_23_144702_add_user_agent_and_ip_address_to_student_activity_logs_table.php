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
        Schema::table('student_activity_logs', function (Blueprint $table) {
            $table->string('user_agent')->nullable()->after('description');
            $table->string('ip_address')->nullable()->after('user_agent');
            $table->string('session_id')->nullable()->after('ip_address');
            $table->integer('duration_seconds')->nullable()->after('session_id');
            $table->json('metadata')->nullable()->after('duration_seconds');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('student_activity_logs', function (Blueprint $table) {
            $table->dropColumn(['user_agent', 'ip_address', 'session_id', 'duration_seconds', 'metadata']);
        });
    }
};
