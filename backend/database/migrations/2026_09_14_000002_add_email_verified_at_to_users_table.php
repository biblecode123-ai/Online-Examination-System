<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real email-verification timestamp for users.
 *
 * Transition strategy (soft intro, Phase 0.3): accounts marked verified by
 * the legacy boolean (all Google sign-ups) keep their verified status via a
 * backfill; everyone else stays unverified but is NOT locked out — nothing
 * in this migration enforces verification. Enforcement decisions are made
 * later per endpoint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'email_verified_at')) {
                $table->timestamp('email_verified_at')->nullable()->after('email_verified');
            }
        });

        // Honor the legacy flag: whatever the boolean considered verified
        // stays verified, with the migration time as the verification moment.
        if (Schema::hasColumn('users', 'email_verified')) {
            DB::table('users')
                ->where('email_verified', 1)
                ->whereNull('email_verified_at')
                ->update(['email_verified_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }
};
