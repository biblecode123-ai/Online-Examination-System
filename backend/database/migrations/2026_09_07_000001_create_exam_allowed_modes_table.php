<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-exam allowed attempt modes.
 *
 * Previously the allowed modes for an exam were derived at runtime from the
 * exam category slug (ExamCategory::getAllowedModes()). This pivot lets an
 * administrator explicitly configure which modes (study/test/gaming/real_state)
 * an exam supports. When no rows exist for an exam, the category-derived
 * defaults remain in force (backward compatible).
 */
return new class extends Migration
{
    private function indexExists(string $table, string $indexName): bool
    {
        $results = DB::select(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            [$table, $indexName]
        );

        return count($results) > 0;
    }

    public function up(): void
    {
        if (!Schema::hasTable('exam_allowed_modes')) {
            Schema::create('exam_allowed_modes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('exam_mode_id')->constrained('exam_modes')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['exam_id', 'exam_mode_id'], 'uq_exam_allowed_modes');
                $table->index('exam_mode_id', 'idx_exam_allowed_modes_mode');
            });
        }

        if (!$this->indexExists('exam_attempts', 'idx_attempts_mode_status')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->index(['exam_mode_id', 'status'], 'idx_attempts_mode_status');
            });
        }
    }

    public function down(): void
    {
        if ($this->indexExists('exam_attempts', 'idx_attempts_mode_status')) {
            Schema::table('exam_attempts', function (Blueprint $table) {
                $table->dropIndex('idx_attempts_mode_status');
            });
        }

        Schema::dropIfExists('exam_allowed_modes');
    }
};
