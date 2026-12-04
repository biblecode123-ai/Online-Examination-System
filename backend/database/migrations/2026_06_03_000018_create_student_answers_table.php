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
        Schema::create('student_answers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
    $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
    $table->string('selected_option')->nullable();
    $table->boolean('is_correct')->default(false);
    $table->integer('points')->nullable();
    $table->timestamp('answered_at')->nullable();
});
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('student_answers');
    }
};
