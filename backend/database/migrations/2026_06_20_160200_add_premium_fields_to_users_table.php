<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'is_premium')) {
                    $table->boolean('is_premium')->default(false)->after('telegram_link_expires_at');
                }
                if (!Schema::hasColumn('users', 'premium_started_at')) {
                    $table->timestamp('premium_started_at')->nullable()->after('is_premium');
                }
                if (!Schema::hasColumn('users', 'premium_expires_at')) {
                    $table->timestamp('premium_expires_at')->nullable()->after('premium_started_at');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $drop = [];
                if (Schema::hasColumn('users', 'is_premium')) $drop[] = 'is_premium';
                if (Schema::hasColumn('users', 'premium_started_at')) $drop[] = 'premium_started_at';
                if (Schema::hasColumn('users', 'premium_expires_at')) $drop[] = 'premium_expires_at';
                if ($drop) $table->dropColumn($drop);
            });
        }
    }
};
