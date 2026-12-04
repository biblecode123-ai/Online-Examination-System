<?php

/**
 * Laravel Migration File
 * 
 * Run this on your Laravel backend server:
 * 1. Save this file to: database/migrations/2026_03_23_000000_add_missing_columns_to_student_activity_logs_table.php
 * 2. Run: php artisan migrate
 */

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
        Schema::table('student_activity_logs', function (Blueprint $table) {
            // Add user_agent column after description
            if (!Schema::hasColumn('student_activity_logs', 'user_agent')) {
                $table->string('user_agent', 500)->nullable()->after('description');
            }
            
            // Add ip_address column after user_agent
            if (!Schema::hasColumn('student_activity_logs', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('user_agent');
            }
            
            // Add session_id column after ip_address
            if (!Schema::hasColumn('student_activity_logs', 'session_id')) {
                $table->string('session_id', 100)->nullable()->after('ip_address');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_activity_logs', function (Blueprint $table) {
            $table->dropColumn(['user_agent', 'ip_address', 'session_id']);
        });
    }
};
