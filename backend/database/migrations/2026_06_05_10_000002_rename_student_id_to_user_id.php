<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Check if student_id column exists and rename to user_id
        if (Schema::hasColumn('student_activity_logs', 'student_id')) {
            // SQLite (test suite) recreates the table on renameColumn, which
            // drops the FK with it — dropForeign would throw there.
            $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
            Schema::table('student_activity_logs', function (Blueprint $table) use ($isSqlite) {
                if (! $isSqlite) {
                    // Drop the foreign key first
                    $table->dropForeign(['student_id']);
                }
                // Rename the column
                $table->renameColumn('student_id', 'user_id');
                // Add foreign key back with new name
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('student_activity_logs', 'user_id')) {
            $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
            Schema::table('student_activity_logs', function (Blueprint $table) use ($isSqlite) {
                if (! $isSqlite) {
                    $table->dropForeign(['user_id']);
                }
                $table->renameColumn('user_id', 'student_id');
                $table->foreign('student_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};