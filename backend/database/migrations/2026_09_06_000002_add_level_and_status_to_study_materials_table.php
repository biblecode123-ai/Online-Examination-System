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
        Schema::table('study_materials', function (Blueprint $table) {
            // Add level column to track academic hierarchy level
            if (!Schema::hasColumn('study_materials', 'level')) {
                $table->string('level')->nullable()->after('type')->index();
            }
            
            // Add status column to track publication status
            if (!Schema::hasColumn('study_materials', 'status')) {
                $table->string('status')->nullable()->default('published')->after('level')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropColumn(['level', 'status']);
        });
    }
};
