<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'registration_source')) {
                $table->string('registration_source', 50)->nullable()->after('role_id')
                    ->comment('Marketing channel: TikTok, Telegram, Google, Facebook, Referral, Organic');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'registration_source')) {
                $table->dropColumn('registration_source');
            }
        });
    }
};
