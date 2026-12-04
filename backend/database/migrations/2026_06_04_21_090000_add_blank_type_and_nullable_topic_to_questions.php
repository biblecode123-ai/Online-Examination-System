<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';

        if ($isMysql) {
            // 1. Add 'blank' to the question_type enum
            DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('multiple_choice','true_false','matching','essay','blank') NOT NULL");
            // 2. Make topic_id nullable at the DB level
            DB::statement("ALTER TABLE questions MODIFY COLUMN topic_id BIGINT UNSIGNED NULL");
        } else {
            // Cross-database: SQLite has no enum enforcement; just relax nullability
            Schema::table('questions', function (Blueprint $table) {
                $table->unsignedBigInteger('topic_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';

        if ($isMysql) {
            DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('multiple_choice','true_false','matching','essay') NOT NULL");
            DB::statement("ALTER TABLE questions MODIFY COLUMN topic_id BIGINT UNSIGNED NOT NULL");
        } else {
            Schema::table('questions', function (Blueprint $table) {
                $table->unsignedBigInteger('topic_id')->nullable(false)->change();
            });
        }
    }
};
