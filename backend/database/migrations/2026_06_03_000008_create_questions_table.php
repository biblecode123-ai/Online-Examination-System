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
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            // Each question MUST belong to an exam (enforced by NOT NULL foreign key)
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            // topic_id added here - was missing causing migrate:fresh to fail on later FK/index migrations
            $table->foreignId('topic_id')->constrained('topics')->cascadeOnDelete();
            $table->text('question_text');
            $table->string('question_image')->nullable();
            $table->string('question_type', 50);
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->boolean('approved')->default(false);
            $table->integer('order_number')->default(0);
            $table->integer('points')->nullable()->default(1);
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
        Schema::dropIfExists('questions');
    }
};
