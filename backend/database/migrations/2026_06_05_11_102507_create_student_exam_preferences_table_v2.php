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
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Schema::dropIfExists('student_exam_preferences');
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Schema::create('student_exam_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('category_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('student_exam_preferences');
    }
};
