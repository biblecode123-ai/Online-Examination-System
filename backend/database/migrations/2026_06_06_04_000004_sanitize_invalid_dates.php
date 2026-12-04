<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Fix invalid datetime values in questions table that cause Carbon and Migration failures
        try {
            DB::statement("UPDATE questions SET created_at = NOW() WHERE created_at = '0000-00-00 00:00:00' OR created_at IS NULL");
            DB::statement("UPDATE questions SET updated_at = NOW() WHERE updated_at = '0000-00-00 00:00:00' OR updated_at IS NULL");
            
            // Also check other tables that might have this issue from legacy imports
            if (Schema::hasTable('exams')) {
                DB::statement("UPDATE exams SET created_at = NOW() WHERE created_at = '0000-00-00 00:00:00' OR created_at IS NULL");
            }
            
            if (Schema::hasTable('topics')) {
                DB::statement("UPDATE topics SET created_at = NOW() WHERE created_at = '0000-00-00 00:00:00' OR created_at IS NULL");
            }
        } catch (\Exception $e) {
            // Log error but don't fail migration
            \Illuminate\Support\Facades\Log::error('Date hotfix failed: ' . $e->getMessage());
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // No reverse needed
    }
};
