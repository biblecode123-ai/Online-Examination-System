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
        Schema::table('plans', function (Blueprint $table) {
            if (!Schema::hasColumn('plans', 'trial_type')) {
                $table->enum('trial_type', ['time', 'feature'])->default('time')->after('duration_days');
            }
            if (!Schema::hasColumn('plans', 'feature_limits')) {
                $table->json('feature_limits')->nullable()->after('trial_type');
            }
            if (!Schema::hasColumn('plans', 'has_unlimited_access')) {
                $table->boolean('has_unlimited_access')->default(false)->after('feature_limits');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['trial_type', 'feature_limits', 'has_unlimited_access']);
        });
    }
};
