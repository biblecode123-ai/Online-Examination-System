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
        Schema::table('questions', function (Blueprint $table) {
            // Remove legacy columns
            if (Schema::hasColumn('questions', 'exam_id')) {
                $table->dropForeign(['exam_id']);
                $table->dropColumn('exam_id');
            }
            if (Schema::hasColumn('questions', 'course_id')) {
                $table->dropForeign(['course_id']);
                $table->dropColumn('course_id');
            }
            if (Schema::hasColumn('questions', 'chapter_id')) {
                $table->dropForeign(['chapter_id']);
                $table->dropColumn('chapter_id');
            }
            if (Schema::hasColumn('questions', 'year_relevance')) {
                $table->dropColumn('year_relevance');
            }
        });

        Schema::table('topics', function (Blueprint $table) {
            // Remove legacy course_id
            if (Schema::hasColumn('topics', 'course_id')) {
                $table->dropForeign(['course_id']);
                $table->dropColumn('course_id');
            }
        });

        Schema::table('exams', function (Blueprint $table) {
            // Remove legacy exam_type
            if (Schema::hasColumn('exams', 'exam_type')) {
                $table->dropColumn('exam_type');
            }
            // Add course_id for course-based exams
            if (!Schema::hasColumn('exams', 'course_id')) {
                $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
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
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained()->nullOnDelete();
            $table->string('year_relevance')->nullable();
        });

        Schema::table('topics', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('exams', function (Blueprint $table) {
            $table->enum('exam_type', ['normal','gaming']);
            $table->dropForeign(['course_id']);
            $table->dropColumn('course_id');
        });
    }
};
