<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Question ids an attempt is allowed to cover.
     *
     * NULL = every question of the exam (the normal case). A non-null list is
     * stored when the attempt is CAPPED by the access rules — a non-Premium
     * student on a Premium exam in an eligible department only ever sees the
     * first N questions, so submission/grading must count exactly those N
     * instead of the whole exam.
     */
    public function up(): void
    {
        if (! Schema::hasTable('exam_attempts')) {
            return;
        }

        if (! Schema::hasColumn('exam_attempts', 'access_question_ids')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->json('access_question_ids')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('exam_attempts') && Schema::hasColumn('exam_attempts', 'access_question_ids')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropColumn('access_question_ids');
            });
        }
    }
};
