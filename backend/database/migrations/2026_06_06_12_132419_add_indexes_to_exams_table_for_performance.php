<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('exams', function (Blueprint $table) {
            // Add composite index for category queries
            $table->index(['category_id', 'created_at'], 'exams_category_created_index');
            
            // Add index for exam title searches
            $table->index('exam_title', 'exams_title_index');
            
            // Add index for status filtering
            $table->index('is_active', 'exams_active_index');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('exams', function (Blueprint $table) {
            // Drop the indexes
            $table->dropIndex('exams_category_created_index');
            $table->dropIndex('exams_title_index');
            $table->dropIndex('exams_active_index');
        });
    }
};
