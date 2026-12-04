<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database-level idempotency for the Daily Quiz: one post per department per
 * scheduled DAY, enforced by a unique constraint instead of only the command's
 * exists() check (queue retries / double scheduler ticks can otherwise create
 * duplicate posts).
 *
 * scheduled_for is a full timestamp, so it cannot key a "once per day" rule on
 * its own — a plain scheduled_date column carries the department's local date
 * (written by the command) and the unique constraint keys on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_daily_posts', function (Blueprint $table) {
            $table->date('scheduled_date')->nullable()->after('scheduled_for');
            $table->unique(['department_id', 'scheduled_date'], 'uq_telegram_daily_post_day');
        });

        // Backfill existing rows so the constraint's columns are meaningful.
        // (Historic rows left NULL by a failed backfill are simply unconstrained
        // — MySQL unique indexes ignore NULLs — which is acceptable for history.)
        DB::table('telegram_daily_posts')
            ->whereNull('scheduled_date')
            ->orderBy('id')
            ->chunkById(500, function ($posts) {
                foreach ($posts as $post) {
                    DB::table('telegram_daily_posts')
                        ->where('id', $post->id)
                        ->update(['scheduled_date' => substr((string) $post->scheduled_for, 0, 10)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('telegram_daily_posts', function (Blueprint $table) {
            $table->dropUnique('uq_telegram_daily_post_day');
            $table->dropColumn('scheduled_date');
        });
    }
};
