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
       Schema::create('exam_questions', function (Blueprint $table) {
    $table->id();
    $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
    $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
    $table->integer('order_number')->nullable();
});
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('exam_questions');
    }
};
