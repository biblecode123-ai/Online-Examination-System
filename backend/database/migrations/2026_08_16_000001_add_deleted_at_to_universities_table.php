<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the `deleted_at` column the University model's SoftDeletes trait
     * requires. The model uses SoftDeletes (withTrashed/restore/trash fallback
     * in the controller), but the column was never created — every Eloquent
     * query added `where universities.deleted_at is null` and failed with
     * SQLSTATE 42S22, surfacing as HTTP 500 "A database error occurred" on
     * /api/v1/universities and the BI dashboard endpoints.
     *
     * Additive and non-destructive: existing rows are unaffected (deleted_at
     * stays NULL = not deleted). Safe to run on the production database.
     */
    public function up(): void
    {
        if (Schema::hasTable('universities') && !Schema::hasColumn('universities', 'deleted_at')) {
            Schema::table('universities', function (Blueprint $table) {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('universities') && Schema::hasColumn('universities', 'deleted_at')) {
            Schema::table('universities', function (Blueprint $table) {
                // Dropping the column also drops its index (MySQL behavior).
                $table->dropColumn('deleted_at');
            });
        }
    }
};
