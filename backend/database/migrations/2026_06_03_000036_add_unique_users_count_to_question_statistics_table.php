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
        Schema::table('question_statistics', function (Blueprint $table) {
            $table->unsignedInteger('unique_users_count')->default(0)->after('skipped_answers');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('question_statistics', function (Blueprint $table) {
            $table->dropColumn('unique_users_count');
        });
    }
};
