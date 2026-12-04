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
        Schema::create('notifications', function (Blueprint $user_notifications) {
            $user_notifications->id();
            $user_notifications->foreignId('user_id')->constrained()->onDelete('cascade');
            $user_notifications->string('title');
            $user_notifications->text('message');
            $user_notifications->string('type')->default('info'); // info, success, warning, danger
            $user_notifications->boolean('is_read')->default(false);
            $user_notifications->json('data')->nullable(); // For routing/deep links
            $user_notifications->timestamps();
            $user_notifications->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('notifications');
    }
};
