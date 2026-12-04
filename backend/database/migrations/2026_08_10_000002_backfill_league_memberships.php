<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Backfill: this migration previously enrolled every XP-earning student into
 * their "bracket" league by reading quiz_engine_xp_awards (the removed
 * parallel quiz engine). The Quiz feature now lives on the existing
 * Exam/Question system and league memberships are created explicitly when a
 * student joins a league, so there is nothing to backfill.
 *
 * Kept as a documented no-op so migration history stays intact and fresh
 * environments migrate cleanly (the quiz_engine_* tables no longer exist).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Intentionally a no-op — see class docblock.
    }

    public function down(): void
    {
        // Nothing to reverse.
    }
};
