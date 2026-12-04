<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('telegram_daily_post_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_daily_post_id')->constrained('telegram_daily_posts')->onDelete('cascade');
            $table->foreignId('question_id')->constrained('questions')->onDelete('cascade');
            $table->unsignedInteger('question_order');
            $table->timestamps();

            $table->index('telegram_daily_post_id');
            $table->index('question_id');
            $table->unique(['telegram_daily_post_id', 'question_id'], 'post_question_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('telegram_daily_post_questions');
    }
};
