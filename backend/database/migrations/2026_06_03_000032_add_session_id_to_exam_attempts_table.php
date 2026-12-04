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
            if (!Schema::hasColumn('exam_attempts', 'session_id')) {
                $table->string('session_id')->nullable()->after('student_id');
            }
            if (!Schema::hasColumn('exam_attempts', 'status')) {
                $table->string('status')->default('started')->after('end_time');
            }
            if (!Schema::hasColumn('exam_attempts', 'correct_answers')) {
                $table->integer('correct_answers')->nullable()->after('score');
            }
            if (!Schema::hasColumn('exam_attempts', 'time_taken')) {
                $table->integer('time_taken')->nullable()->after('correct_answers');
            }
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
            $table->dropColumn(['session_id', 'status', 'correct_answers', 'time_taken']);
        });
    }
};
