<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real Exam Mode — Phase 1 foundation (additive only).
 *
 * - exams: exam_password_hash (one-way hash; legacy `password` kept only for
 *   transparent upgrade and is never written by new code), real_exam_settings
 *   (per-exam JSON configuration).
 * - exam_attempts: per-attempt session/audit columns + the stable per-attempt
 *   question/option ordering (randomization stays stable across refreshes).
 * - exam_attempt_events: anti-cheating audit trail (new table; none existed).
 *
 * Existing categories/modes/exams are untouched: every column is nullable or
 * defaulted, so legacy rows keep working unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            if (!Schema::hasColumn('exams', 'exam_password_hash')) {
                $table->string('exam_password_hash')->nullable()->after('password');
            }
            if (!Schema::hasColumn('exams', 'real_exam_settings')) {
                $table->json('real_exam_settings')->nullable()->after('exam_password_hash');
            }
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_attempts', 'attempt_number')) {
                $table->unsignedInteger('attempt_number')->default(1)->after('exam_mode_id');
            }
            if (!Schema::hasColumn('exam_attempts', 'session_token_hash')) {
                $table->string('session_token_hash', 64)->nullable()->after('attempt_number');
            }
            if (!Schema::hasColumn('exam_attempts', 'last_activity_at')) {
                $table->timestamp('last_activity_at')->nullable()->after('session_token_hash');
            }
            if (!Schema::hasColumn('exam_attempts', 'violation_score')) {
                $table->unsignedInteger('violation_score')->default(0)->after('last_activity_at');
            }
            if (!Schema::hasColumn('exam_attempts', 'auto_submitted_at')) {
                $table->timestamp('auto_submitted_at')->nullable()->after('violation_score');
            }
            if (!Schema::hasColumn('exam_attempts', 'question_order')) {
                $table->json('question_order')->nullable()->after('auto_submitted_at');
            }

            // Query patterns: active-attempt lookup per (exam, user), and
            // expiry sweeps by status + expires_at.
            $hasLookupIndex = $this->indexExists('exam_attempts', 'real_exam_active_lookup');
            if (!$hasLookupIndex) {
                $table->index(['exam_id', 'user_id', 'attempt_status'], 'real_exam_active_lookup');
            }
        });

        if (!Schema::hasTable('exam_attempt_events')) {
            Schema::create('exam_attempt_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('attempt_id')->constrained('exam_attempts')->cascadeOnDelete();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('event_type', 48);
                $table->string('severity', 16)->default('info');
                $table->unsignedInteger('violation_weight')->default(0);
                $table->json('metadata')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['attempt_id', 'occurred_at']);
                $table->index(['exam_id', 'event_type']);
                $table->index(['user_id', 'event_type']);
            });
        }
    }

    private function indexExists(string $table, string $indexName): bool
    {
        try {
            if (DB::getDriverName() === 'sqlite') {
                return collect(DB::select("PRAGMA index_list({$table})"))
                    ->contains(fn ($i) => $i->name === $indexName);
            }

            return DB::select("SHOW INDEX FROM {$table} WHERE Key_name = ?", [$indexName]) !== [];
        } catch (Throwable) {
            return false;
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_events');

        Schema::table('exam_attempts', function (Blueprint $table) {
            foreach (['attempt_number', 'session_token_hash', 'last_activity_at', 'violation_score', 'auto_submitted_at', 'question_order'] as $col) {
                if (Schema::hasColumn('exam_attempts', $col)) {
                    $table->dropColumn($col);
                }
            }
            $hasLookupIndex = $this->indexExists('exam_attempts', 'real_exam_active_lookup');
            if ($hasLookupIndex) {
                $table->dropIndex('real_exam_active_lookup');
            }
        });

        Schema::table('exams', function (Blueprint $table) {
            foreach (['exam_password_hash', 'real_exam_settings'] as $col) {
                if (Schema::hasColumn('exams', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
