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
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Schema::dropIfExists('telegram_campaigns');
        if (\DB::getDriverName() === 'mysql') \DB::statement('SET FOREIGN_KEY_CHECKS=1');

        Schema::create('telegram_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('campaign_name');
            $table->enum('campaign_type', ['announcement', 'promotional', 'reminder', 'notification', 'survey']);
            $table->enum('target_audience', ['all', 'students', 'teachers', 'admins', 'specific_roles', 'specific_users']);
            $table->text('message_content');
            $table->string('media_url')->nullable();
            $table->string('button_text', 50)->nullable();
            $table->string('button_url')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('send_immediately')->default(false);
            $table->json('target_roles')->nullable();
            $table->json('target_specific_users')->nullable();
            $table->json('metadata')->nullable();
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
        Schema::dropIfExists('telegram_campaigns');
    }
};
