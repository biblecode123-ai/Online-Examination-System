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
        // Remove related_questions column from questions table
        Schema::table('questions', function (Blueprint $table) {
            if (Schema::hasColumn('questions', 'related_questions')) {
                $table->dropColumn('related_questions');
            }
        });

        // Remove topic_id from exam_categories if it exists (shouldn't be there)
        Schema::table('exam_categories', function (Blueprint $table) {
            if (Schema::hasColumn('exam_categories', 'topic_id')) {
                $table->dropForeign(['topic_id']);
                $table->dropColumn('topic_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        // Add back related_questions column
        Schema::table('questions', function (Blueprint $table) {
            $table->json('related_questions')->nullable();
        });
    }
};
