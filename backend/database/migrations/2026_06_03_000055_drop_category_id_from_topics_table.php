<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Check if column exists before dropping (for compatibility)
        if (Schema::hasColumn('topics', 'category_id')) {
            // SQLite (test suite) recreates the table on dropColumn, which
            // removes the FK with it — dropForeign would throw there.
            $isSqlite = Schema::getConnection()->getDriverName() === 'sqlite';
            Schema::table('topics', function (Blueprint $table) use ($isSqlite) {
                if (! $isSqlite) {
                    $table->dropForeign(['category_id']);
                }
                $table->dropColumn('category_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->unsignedBigInteger('category_id')->nullable();
            $table->foreign('category_id')->references('id')->on('exam_categories')->onDelete('cascade');
        });
    }
};
