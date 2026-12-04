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
        Schema::table('questions', function (Blueprint $table) {
            // Add answer column for text-based questions (blank, essay)
            // Only add if column doesn't exist
            if (!Schema::hasColumn('questions', 'answer')) {
                $table->text('answer')->nullable()->after('explanation');
            }

            // points column already exists in base questions table (082400_create_questions_table.php)
            // Skip adding it again to avoid duplicate column error
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'answer')) {
                $table->dropColumn('answer');
            }
        });
    }
};
