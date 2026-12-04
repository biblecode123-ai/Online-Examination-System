<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('telegram_daily_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->onDelete('cascade');
            $table->foreignId('telegram_setting_id')->constrained('department_telegram_settings')->onDelete('cascade');
            $table->string('chat_id');
            $table->timestamp('scheduled_for');
            $table->timestamp('sent_at')->nullable();
            $table->string('status')->default('pending'); // pending, sending, sent, failed, skipped
            $table->unsignedInteger('question_count')->default(0);
            $table->string('telegram_message_id')->nullable();
            $table->text('message_text')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();

            $table->index('department_id');
            $table->index('telegram_setting_id');
            $table->index('scheduled_for');
            $table->index('status');
            $table->unique(['telegram_setting_id', 'scheduled_for'], 'telegram_setting_date_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('telegram_daily_posts');
    }
};
