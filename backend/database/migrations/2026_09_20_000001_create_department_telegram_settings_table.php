<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('department_telegram_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->unique()->constrained()->onDelete('cascade');
            $table->string('chat_id');
            $table->string('chat_type')->nullable();
            $table->string('title')->nullable();
            $table->string('username')->nullable();
            $table->boolean('enabled')->default(false)->index();
            $table->unsignedTinyInteger('questions_per_day')->default(5);
            $table->time('send_time')->nullable();
            $table->string('timezone')->default('Africa/Addis_Ababa');
            $table->string('selection_mode')->default('blueprint');
            $table->string('difficulty_mode')->default('mixed');
            $table->string('answer_reveal_mode')->default('none');
            $table->timestamp('last_successful_sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('department_telegram_settings');
    }
};
