<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasColumn('exam_questions', 'points')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->integer('points')->nullable()->default(1);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (Schema::hasColumn('exam_questions', 'points')) {
            Schema::table('exam_questions', function (Blueprint $table) {
                $table->dropColumn('points');
            });
        }
    }
};
