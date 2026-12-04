<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->index(['course_id', 'chapter_id', 'topic_id'], 'idx_study_materials_course_chapter_topic');
            $table->index(['department_id', 'course_id'], 'idx_study_materials_dept_course');
            $table->index(['created_by', 'is_active'], 'idx_study_materials_creator_active');
        });
    }

    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropIndex('idx_study_materials_course_chapter_topic');
            $table->dropIndex('idx_study_materials_dept_course');
            $table->dropIndex('idx_study_materials_creator_active');
        });
    }
};
