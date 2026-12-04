<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-1 Timer normalization: exam attempts get an authoritative `expires_at`
 * computed at start time from the exam's duration (unit-aware seconds).
 * This removes the minutes-vs-seconds mismatch where a 120-minute exam
 * expired after ~120 seconds, and gives the server a single timestamp to
 * enforce — no live re-derivation, no clock-trust on the client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (! Schema::hasColumn('exam_attempts', 'expires_at')) {
                $table->dateTime('expires_at')->nullable()->after('start_time');
            }
        });

        // Scheduler hot path: find expired in-progress attempts by index.
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (! $this->indexExists('exam_attempts', 'idx_attempts_active_expiry')) {
                $table->index(['status', 'expires_at'], 'idx_attempts_active_expiry');
            }
        });

        // Backfill active attempts from start_time + exam total_time (minutes).
        try {
            DB::statement("
                UPDATE exam_attempts ea
                JOIN exams e ON ea.exam_id = e.id
                SET ea.expires_at = DATE_ADD(ea.start_time, INTERVAL COALESCE(e.total_time, 1440) MINUTE)
                WHERE ea.status IN ('started', 'in_progress')
                  AND ea.expires_at IS NULL
            ");
        } catch (\Throwable $e) {
            // Fallback for drivers without JOIN-UPDATE syntax
            $active = DB::table('exam_attempts')
                ->whereIn('status', ['started', 'in_progress'])
                ->whereNull('expires_at')
                ->get();

            foreach ($active as $attempt) {
                $exam = DB::table('exams')->find($attempt->exam_id);
                $minutes = $exam->total_time ?? 1440;

                DB::table('exam_attempts')
                    ->where('id', $attempt->id)
                    ->update(['expires_at' => date('Y-m-d H:i:s', strtotime($attempt->start_time." +{$minutes} minutes"))]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if ($this->indexExists('exam_attempts', 'idx_attempts_active_expiry')) {
                $table->dropIndex('idx_attempts_active_expiry');
            }
            if (Schema::hasColumn('exam_attempts', 'expires_at')) {
                $table->dropColumn('expires_at');
            }
        });
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            return ! empty(DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$index]));
        } catch (\Throwable) {
            return false;
        }
    }
};
