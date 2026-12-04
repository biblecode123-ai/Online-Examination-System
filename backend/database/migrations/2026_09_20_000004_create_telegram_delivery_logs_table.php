<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('telegram_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_daily_post_id')->nullable()->constrained('telegram_daily_posts')->onDelete('set null');
            $table->foreignId('department_id')->nullable()->constrained('departments')->onDelete('set null');
            $table->string('action');
            $table->text('request_summary')->nullable();
            $table->string('response_status')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('telegram_delivery_logs');
    }
};
