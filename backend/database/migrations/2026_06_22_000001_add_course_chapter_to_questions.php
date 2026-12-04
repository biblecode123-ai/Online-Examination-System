<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Fix invalid zero-date values that break strict SQL mode
        DB::statement("SET @OLD_SQL_MODE = @@SESSION.sql_mode");
        DB::statement("SET SESSION sql_mode = REPLACE(REPLACE(REPLACE(@@SESSION.sql_mode, 'NO_ZERO_DATE', ''), 'NO_ZERO_IN_DATE', ''), 'STRICT_TRANS_TABLES', '')");
        DB::statement("UPDATE questions SET created_at = NOW() WHERE created_at = '0000-00-00 00:00:00' OR created_at IS NULL");
        DB::statement("UPDATE questions SET updated_at = NOW() WHERE updated_at = '0000-00-00 00:00:00' OR updated_at IS NULL");

        Schema::table('questions', function (Blueprint $table) {
            if (!Schema::hasColumn('questions', 'course_id')) {
                $table->unsignedBigInteger('course_id')->nullable()->after('topic_id');
            }
            if (!Schema::hasColumn('questions', 'chapter_id')) {
                $table->unsignedBigInteger('chapter_id')->nullable()->after('course_id');
            }
        });

        // Populate course_id and chapter_id from the topic → chapter → course chain
        DB::statement('
            UPDATE questions q
            LEFT JOIN topics t ON q.topic_id = t.id
            LEFT JOIN chapters ch ON t.chapter_id = ch.id
            LEFT JOIN courses c ON ch.course_id = c.id
            SET q.course_id = c.id, q.chapter_id = ch.id
            WHERE q.course_id IS NULL
        ');

        // Now add foreign key constraints
        Schema::table('questions', function (Blueprint $table) {
            $table->foreign('course_id')->references('id')->on('courses')->nullOnDelete();
            $table->foreign('chapter_id')->references('id')->on('chapters')->nullOnDelete();
        });

        DB::statement("SET SESSION sql_mode = @OLD_SQL_MODE");
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropForeign(['course_id']);
            $table->dropForeign(['chapter_id']);
            $table->dropColumn(['course_id', 'chapter_id']);
        });
    }
};
