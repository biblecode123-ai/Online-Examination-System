<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamMode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Per-exam allowed attempt modes.
 *
 * Covers:
 *  - Mode alias normalization (real-exam / real_exam / real_state → real_state)
 *  - Explicit pivot configuration wins over category defaults
 *  - Disallowed modes are rejected
 *  - Empty configuration falls back to category defaults
 */
class ExamAllowedModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('exam_modes')) {
            $this->markTestSkipped('exam_modes table not present — run migrations.');
        }
    }

    private function makeExam(array $categoryAttrs = []): Exam
    {
        $category = ExamCategory::create(array_merge([
            'name' => 'Test Academic',
            'slug' => 'test-academic',
        ], $categoryAttrs));

        // `exams.created_by` is a NOT NULL foreign key. Insert the author
        // directly instead of via UserFactory: the factory also writes a
        // `role` column the current schema doesn't have.
        $authorId = DB::table('users')->insertGetId([
            'name' => 'Modes Test Author',
            'email' => 'modes-test-' . uniqid() . '@example.test',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Exam::create([
            'exam_title' => 'Modes Test Exam',
            'total_time' => 60,
            'category_id' => $category->id,
            'created_by' => $authorId,
            'is_active' => true,
        ]);
    }

    public function test_mode_alias_normalization(): void
    {
        $this->assertSame('real_state', Exam::normalizeModeName('real-exam'));
        $this->assertSame('real_state', Exam::normalizeModeName('real_exam'));
        // The real-mode page sends 'real-mode', which normalizes to 'real_mode'
        // — it has to resolve too, or that page can never start an attempt.
        $this->assertSame('real_state', Exam::normalizeModeName('real-mode'));
        $this->assertSame('real_state', Exam::normalizeModeName('REAL  STATE'));
        $this->assertSame('gaming', Exam::normalizeModeName('Gaming'));
        $this->assertNull(Exam::normalizeModeName(null));
    }

    public function test_unconfigured_exam_falls_back_to_category_defaults(): void
    {
        $exam = $this->makeExam();

        $names = $exam->getAllowedModeNames();

        $this->assertContains('test', $names);
        $this->assertContains('study', $names);
    }

    public function test_quiz_category_defaults_to_gaming_only(): void
    {
        $exam = $this->makeExam(['name' => 'Quiz', 'slug' => 'quiz']);

        $this->assertSame(['gaming'], $exam->getAllowedModeNames());
    }

    public function test_real_exam_category_defaults_to_real_state_only(): void
    {
        $exam = $this->makeExam(['name' => 'Exit', 'slug' => 'realexam', 'is_real_exam' => true]);

        $this->assertSame(['real_state'], $exam->getAllowedModeNames());
    }

    public function test_explicit_configuration_overrides_category_defaults(): void
    {
        $exam = $this->makeExam();

        $exam->syncAllowedModes(['study', 'gaming']);

        $names = $exam->fresh()->getAllowedModeNames();

        $this->assertEqualsCanonicalizing(['study', 'gaming'], $names);
        $this->assertNotContains('test', $names);
    }

    public function test_sync_rejects_unknown_modes(): void
    {
        $exam = $this->makeExam();

        $this->expectException(\InvalidArgumentException::class);
        $exam->syncAllowedModes(['study', 'nonexistent-mode']);
    }

    public function test_alias_resolves_to_catalog_row_when_syncing(): void
    {
        $exam = $this->makeExam();

        // Client/CMS may still send the legacy 'real_exam' alias
        $exam->syncAllowedModes(['real_exam']);

        $this->assertSame(['real_state'], $exam->fresh()->getAllowedModeNames());
    }

    public function test_catalog_contains_the_four_canonical_modes(): void
    {
        foreach (['study', 'test', 'gaming', 'real_state'] as $name) {
            $this->assertDatabaseHas('exam_modes', ['name' => $name, 'deleted_at' => null]);
        }
    }
}
