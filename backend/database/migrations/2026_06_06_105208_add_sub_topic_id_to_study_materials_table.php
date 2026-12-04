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
    public function up(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->unsignedBigInteger('sub_topic_id')->nullable()->after('topic_id');
            // Assuming sub_topics table might not exist, we just add the column for now.
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::table('study_materials', function (Blueprint $table) {
            $table->dropColumn('sub_topic_id');
        });
    }
};
