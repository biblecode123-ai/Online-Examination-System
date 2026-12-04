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
        // Update enum to include 'blank' type if missing using raw SQL
        \DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('multiple_choice', 'true_false', 'matching', 'essay', 'blank') NOT NULL");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Revert enum to original values using raw SQL
        \DB::statement("ALTER TABLE questions MODIFY COLUMN question_type ENUM('multiple_choice', 'true_false', 'matching', 'essay') NOT NULL");
    }
};
