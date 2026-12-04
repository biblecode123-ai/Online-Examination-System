<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Composite index on (deleted_at, created_at) accelerates the two most common
     * exam listing queries:
     *   SELECT * FROM exams WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT ? OFFSET ?
     *   SELECT COUNT(*) FROM exams WHERE deleted_at IS NULL
     *
     * Without this index, MariaDB performs a full table scan on every paginated
     * request, which causes 502 gateway timeouts at deep page depths.
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->index(['deleted_at', 'created_at'], 'exams_deleted_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropIndex('exams_deleted_created_index');
        });
    }
};
