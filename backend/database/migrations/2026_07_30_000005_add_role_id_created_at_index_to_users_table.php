<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds a composite index on (role_id, created_at) to speed up the
     * getUserGrowth() BI query. Without this index, the query performs a
     * full table scan on the users table (2,500+ rows) with a correlated
     * subquery to the roles table, causing 502 Gateway Timeouts.
     *
     * The composite index covers:
     * - The JOIN to roles table (role_id)
     * - The date range filter (created_at >= 24 months ago)
     * - The GROUP BY aggregation (YEAR/MONTH of created_at)
     *
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->index(['role_id', 'created_at'], 'idx_users_role_id_created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_role_id_created_at');
        });
    }
};
