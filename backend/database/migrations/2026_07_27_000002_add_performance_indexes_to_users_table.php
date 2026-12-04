<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Composite index on (deleted_at, created_at) accelerates admin user listing:
     *   SELECT * FROM users WHERE deleted_at IS NULL ORDER BY created_at DESC LIMIT ? OFFSET ?
     *   SELECT COUNT(*) FROM users WHERE deleted_at IS NULL
     *
     * Without this index, every paginated user list scans the full table, causing
     * 502 gateway timeouts even at shallow page depths on large user tables.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index(['deleted_at', 'created_at'], 'users_deleted_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_deleted_created_index');
        });
    }
};
