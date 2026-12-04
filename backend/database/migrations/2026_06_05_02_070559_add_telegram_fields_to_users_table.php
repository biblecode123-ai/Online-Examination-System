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
        Schema::table('users', function (Blueprint $table) {
            $table->string('telegram_user_id')->nullable()->unique()->after('telegram_chat_id');
            $table->string('telegram_link_code')->nullable()->after('telegram_user_id');
            $table->timestamp('telegram_link_expires_at')->nullable()->after('telegram_link_code');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_user_id', 'telegram_link_code', 'telegram_link_expires_at']);
        });
    }
};
