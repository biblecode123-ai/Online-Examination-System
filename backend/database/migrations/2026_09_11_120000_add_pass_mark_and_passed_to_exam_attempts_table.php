<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * C-7 Pass-mark snapshot: store used pass mark and pass/fail on exam attempts at submission time,
 * without breaking existing attempts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('exam_attempts', 'pass_mark')) {
                $table->integer('pass_mark')->nullable()->after('score');
            }
            if (!Schema::hasColumn('exam_attempts', 'passed')) {
                $table->boolean('passed')->nullable()->after('pass_mark');
            }
        });

        // Backfill existing completed attempts without breaking them
        try {
            DB::statement("
                UPDATE exam_attempts ea
                JOIN exams e ON ea.exam_id = e.id
                SET ea.pass_mark = COALESCE(e.passing_percentage, 50),
                    ea.passed = (ea.score >= COALESCE(e.passing_percentage, 50))
                WHERE ea.status = 'completed'
                  AND (ea.pass_mark IS NULL OR ea.passed IS NULL)
            ");
        } catch (\Throwable $e) {
            // Fallback for drivers where JOIN update syntax varies
            $completedAttempts = DB::table('exam_attempts')
                ->where('status', 'completed')
                ->where(function ($q) {
                    $q->whereNull('pass_mark')->orWhereNull('passed');
                })
                ->get();

            foreach ($completedAttempts as $attempt) {
                $exam = DB::table('exams')->find($attempt->exam_id);
                $passMark = $exam->passing_percentage ?? 50;
                $passed = (float)($attempt->score ?? 0) >= (float)$passMark;

                DB::table('exam_attempts')
                    ->where('id', $attempt->id)
                    ->update([
                        'pass_mark' => $attempt->pass_mark ?? $passMark,
                        'passed' => $attempt->passed ?? $passed,
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            if (Schema::hasColumn('exam_attempts', 'passed')) {
                $table->dropColumn('passed');
            }
            if (Schema::hasColumn('exam_attempts', 'pass_mark')) {
                $table->dropColumn('pass_mark');
            }
        });
    }
};
