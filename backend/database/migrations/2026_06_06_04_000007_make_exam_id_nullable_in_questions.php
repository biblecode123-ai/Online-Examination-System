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
        // 1. Make exam_id nullable in questions table to support many-to-many properly
        if (Schema::hasColumn('questions', 'exam_id')) {
            // Using raw DB statement to handle potential constraint issues during modification
            DB::statement("ALTER TABLE questions MODIFY COLUMN exam_id BIGINT UNSIGNED NULL");
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('questions', 'exam_id')) {
            DB::statement("ALTER TABLE questions MODIFY COLUMN exam_id BIGINT UNSIGNED NOT NULL");
        }
    }
};
