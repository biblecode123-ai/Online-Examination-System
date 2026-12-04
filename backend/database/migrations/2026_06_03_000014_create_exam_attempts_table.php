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
       Schema::create('exam_attempts', function (Blueprint $table) {
    $table->id();
    $table->foreignId('student_id')->nullable()->constrained('users')->cascadeOnDelete();
    $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
    $table->enum('mode', ['study','test','gaming']);
    $table->decimal('score', 8, 2)->nullable();
    $table->timestamp('start_time')->nullable();
    $table->timestamp('end_time')->nullable();
});
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('exam_attempts');
    }
};
