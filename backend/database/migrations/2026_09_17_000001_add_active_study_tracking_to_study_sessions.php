<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_sessions', function (Blueprint $table) {
            $table->string('status', 16)->default('completed')->after('session_type');
            $table->timestamp('last_activity_at')->nullable()->after('started_at');
            $table->unsignedInteger('active_seconds')->default(0)->after('duration_seconds');
            $table->unsignedInteger('progress_percent')->default(0)->after('completion_percentage');

            $table->index(['user_id', 'status']);
            $table->index(['study_material_id', 'status']);
            $table->index(['last_activity_at']);
        });
    }

    public function down(): void
    {
        Schema::table('study_sessions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropIndex(['study_material_id', 'status']);
            $table->dropIndex(['last_activity_at']);
            $table->dropColumn(['status', 'last_activity_at', 'active_seconds', 'progress_percent']);
        });
    }
};
