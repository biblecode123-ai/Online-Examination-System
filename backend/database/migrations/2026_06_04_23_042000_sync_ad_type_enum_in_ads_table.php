<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Change ad_type enum to match controller validation
        // Use DB::statement for enum changes as it's more reliable for existing tables
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE ads MODIFY COLUMN ad_type ENUM('banner', 'popup', 'video', 'text') NOT NULL");
        }
        // Non-MySQL drivers (SQLite, Postgres): enum is not enforced — no-op.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE ads MODIFY COLUMN ad_type ENUM('image', 'video', 'text') NOT NULL");
        }
    }
};
