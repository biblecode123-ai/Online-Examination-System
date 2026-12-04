<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("SET @OLD_SQL_MODE = @@SESSION.sql_mode");
        DB::statement("SET SESSION sql_mode = ''");

        Schema::table('questions', function (Blueprint $table) {
            $table->string('question_type', 50)->change();
        });

        DB::statement("SET SESSION sql_mode = @OLD_SQL_MODE");
    }

    public function down(): void
    {
        DB::statement("SET @OLD_SQL_MODE = @@SESSION.sql_mode");
        DB::statement("SET SESSION sql_mode = ''");

        DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('mcq', 'multiple_choice', 'true_false', 'short_answer', 'essay', 'matching') NOT NULL");

        DB::statement("SET SESSION sql_mode = @OLD_SQL_MODE");
    }
};
