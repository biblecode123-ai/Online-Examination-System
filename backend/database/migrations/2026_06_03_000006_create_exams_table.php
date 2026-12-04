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
       Schema::create('exams', function (Blueprint $table) {
    $table->id();
    $table->string('exam_title');
    $table->foreignId('category_id')->constrained('exam_categories')->cascadeOnDelete();
    $table->enum('exam_type', ['normal','gaming']);
    $table->integer('total_time');
    $table->integer('points_per_question')->nullable();
    $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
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
        Schema::dropIfExists('exams');
    }
};
