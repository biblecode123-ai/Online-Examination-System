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
            $table->string('academic_year')->nullable()->after('exam_title');
            $table->text('instruction')->nullable()->after('description');
            $table->integer('passing_percentage')->default(50)->after('total_time');
            $table->integer('points_per_question')->default(1)->after('passing_percentage');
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
            $table->dropColumn(['academic_year', 'instruction', 'passing_percentage', 'points_per_question']);
        });
    }
};
