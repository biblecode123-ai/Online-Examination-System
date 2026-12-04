<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Password-set marker (Telegram/Google lockout protection, Phase B follow-up).
 *
 * Social registrations (Telegram, Google) store a random throwaway hash in
 * users.password — the user never knows it. A non-null password column is
 * therefore NOT proof the user can sign in with a password. This column is
 * the source of truth: null = the user never chose a password themselves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_set_at')
                ->nullable()
                ->after('password')
                ->comment('When the user last set their password themselves. Null = never (social sign-ups with throwaway hashes).');
        });

        // Backfill: every pre-existing user either chose a password at
        // registration or through reset/change, so they are treated as
        // password-capable. Only NEW social registrations stay null.
        DB::table('users')
            ->whereNull('password_set_at')
            ->update(['password_set_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_set_at');
        });
    }
};
