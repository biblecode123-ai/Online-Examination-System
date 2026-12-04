<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Telegram authentication identity.
 *
 * telegram_accounts is the source of truth for "which Ofijan user owns this
 * Telegram identity" (Phase 2/3 of the auth design). The legacy
 * users.telegram_* columns keep serving the notification bot
 * (users.telegram_chat_id) and stay read-only going forward.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Unique: one Telegram identity can ever belong to one Ofijan user.
            $table->string('telegram_user_id')->unique();
            $table->string('telegram_username')->nullable();
            $table->string('telegram_first_name')->nullable();
            $table->string('telegram_last_name')->nullable();
            $table->string('telegram_photo_url')->nullable();
            // linked_at: identity bound to this user.
            // authed_at: last successful Telegram login via this identity.
            $table->timestamp('linked_at')->nullable();
            $table->timestamp('authed_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });

        // Adopt existing identities created through the bot link-code flow so
        // those users are not forced to relink. users.telegram_user_id is
        // DB-unique, so rows cannot collide with each other; guard against a
        // re-run after a partial rollback.
        if (Schema::hasColumn('users', 'telegram_user_id')) {
            $existing = DB::table('users')
                ->whereNotNull('telegram_user_id')
                ->where('telegram_user_id', '!=', '')
                ->select('id', 'telegram_user_id', 'telegram_username')
                ->get();

            foreach ($existing as $user) {
                $alreadyMigrated = DB::table('telegram_accounts')
                    ->where('telegram_user_id', $user->telegram_user_id)
                    ->exists();

                if (! $alreadyMigrated) {
                    DB::table('telegram_accounts')->insert([
                        'user_id' => $user->id,
                        'telegram_user_id' => $user->telegram_user_id,
                        'telegram_username' => $user->telegram_username,
                        'linked_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_accounts');
    }
};
