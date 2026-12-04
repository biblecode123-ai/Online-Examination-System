<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Separate workflow switches per department (spec §11):
 *  - daily_quiz_enabled: gates the Daily Quiz send (independent of `enabled`,
 *    which keeps the group reachable for test messages).
 *  - new_question_notifications_enabled: org-level gate for Workflow B;
 *    per-student opt-in (users.telegram_new_question_opt_in) is the privacy gate.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('department_telegram_settings', function (Blueprint $table) {
            if (!Schema::hasColumn('department_telegram_settings', 'daily_quiz_enabled')) {
                $table->boolean('daily_quiz_enabled')->default(true)->after('enabled');
            }
            if (!Schema::hasColumn('department_telegram_settings', 'new_question_notifications_enabled')) {
                $table->boolean('new_question_notifications_enabled')->default(true)->after('daily_quiz_enabled');
            }
        });
    }

    public function down()
    {
        Schema::table('department_telegram_settings', function (Blueprint $table) {
            $table->dropColumn(['daily_quiz_enabled', 'new_question_notifications_enabled']);
        });
    }
};
