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
        // 1. Drop redundant tables
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('user_exams');
        Schema::dropIfExists('showcased_students');

        // 2. Rename table student_activity_logs -> user_activity_logs
        if (Schema::hasTable('student_activity_logs') && !Schema::hasTable('user_activity_logs')) {
            Schema::rename('student_activity_logs', 'user_activity_logs');
        }

        // 3. Drop columns from exams
        if (Schema::hasTable('exams')) {
            Schema::table('exams', function (Blueprint $table) {
                $cols = ['is_real_exam', 'encrypted_title', 'encrypted_description', 'is_daily_quiz', 'show_in_public_list', 'require_admin_approval_for_public', 'quiz_date'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('exams', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        // 4. Drop columns from scholarship_types
        if (Schema::hasTable('scholarship_types')) {
            Schema::table('scholarship_types', function (Blueprint $table) {
                $cols = ['telegram_channel_id', 'telegram_channel_username', 'icon', 'color'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('scholarship_types', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        // 5. Drop columns from student_exam_preferences
        if (Schema::hasTable('student_exam_preferences')) {
            Schema::table('student_exam_preferences', function (Blueprint $table) {
                $cols = ['preferred_topics', 'preferred_time_limit'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('student_exam_preferences', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        // 6. Drop columns from student_scholarship_preferences
        if (Schema::hasTable('student_scholarship_preferences')) {
            Schema::table('student_scholarship_preferences', function (Blueprint $table) {
                $cols = ['preferred_amount_max', 'preferred_currency', 'notification_preferences', 'auto_apply_enabled'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('student_scholarship_preferences', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        // 7. Drop columns from topics
        if (Schema::hasTable('topics')) {
            Schema::table('topics', function (Blueprint $table) {
                if (Schema::hasColumn('topics', 'difficulty')) {
                    $table->dropColumn('difficulty');
                }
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
        if (Schema::hasTable('user_activity_logs') && !Schema::hasTable('student_activity_logs')) {
            Schema::rename('user_activity_logs', 'student_activity_logs');
        }
    }
};
