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
        Schema::table('questions', function (Blueprint $table) {
            // Remove question_image column (will be replaced by question_images table)
            if (Schema::hasColumn('questions', 'question_image')) {
                $table->dropColumn('question_image');
            }
            
            // Add explanation column for Study Mode
            if (!Schema::hasColumn('questions', 'explanation')) {
                $table->text('explanation')->nullable()->after('approved');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            // Restore question_image column
            if (!Schema::hasColumn('questions', 'question_image')) {
                $table->string('question_image')->nullable()->after('question_type');
            }
            
            // Remove explanation column
            if (Schema::hasColumn('questions', 'explanation')) {
                $table->dropColumn('explanation');
            }
        });
    }
};
