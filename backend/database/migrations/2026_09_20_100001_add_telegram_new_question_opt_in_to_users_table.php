<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student-facing Telegram notification preference (Workflow B).
 *
 * The backend enforces this preference before every send — the frontend
 * toggle is presentation only. Default opt-out: students must explicitly
 * enable new-question notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('telegram_new_question_opt_in')->default(false)->after('telegram_chat_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('telegram_new_question_opt_in');
        });
    }
};
