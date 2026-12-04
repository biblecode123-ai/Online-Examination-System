<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;



return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Add timestamps if they do not exist
        if (!Schema::hasColumn('exam_attempts', 'created_at')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->timestamp('created_at')->nullable();
                $table->timestamp('updated_at')->nullable();
            });
        }

        // Make student_id nullable if it exists
        if (Schema::hasColumn('exam_attempts', 'student_id')) {
            $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();

            if ($driver === 'mysql') {
                // Use raw SQL on MySQL to avoid Doctrine DBAL enum type issues
                \DB::statement("ALTER TABLE exam_attempts MODIFY COLUMN student_id BIGINT UNSIGNED NULL");
            } else {
                // Cross-database fallback (SQLite, Postgres, …)
                Schema::table('exam_attempts', function (Blueprint $table) {
                    $table->unsignedBigInteger('student_id')->nullable()->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // No need to revert - this is a fix migration
    }
};
