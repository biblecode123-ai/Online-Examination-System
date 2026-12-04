<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            if (!Schema::hasColumn('study_materials', 'course_id')) {
                $table->foreignId('course_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
            }
            if (!Schema::hasColumn('study_materials', 'chapter_id')) {
                $table->foreignId('chapter_id')->nullable()->after('course_id')->constrained()->nullOnDelete();
            }
            if (!Schema::hasColumn('study_materials', 'topic_id')) {
                $table->foreignId('topic_id')->nullable()->after('chapter_id')->constrained()->nullOnDelete();
            }
            if (!Schema::hasColumn('study_materials', 'content')) {
                $table->longText('content')->nullable()->after('file_path');
            }
            if (!Schema::hasColumn('study_materials', 'view_count')) {
                $table->integer('view_count')->default(0);
            }
            if (!Schema::hasColumn('study_materials', 'rating')) {
                $table->decimal('rating', 3, 2)->nullable();
            }
            if (!Schema::hasColumn('study_materials', 'is_recommended')) {
                $table->boolean('is_recommended')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropForeign(['course_id']);
            $table->dropForeign(['chapter_id']);
            $table->dropForeign(['topic_id']);
            $table->dropColumn(['course_id', 'chapter_id', 'topic_id', 'content', 'view_count', 'rating', 'is_recommended']);
        });
    }
};
