<?php

namespace App\Observers;

use App\Models\Department;
use App\Models\ExamCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Enforces the exam_category_id invariant on departments.
 *
 * A department without an exam category breaks category-based surfaces
 * (Blueprint, Short Notes, department filtering, the Tutorial Package
 * department scope), so a department can never persist in an uncategorized
 * state.
 *
 * Enforcement is layered:
 *  - DepartmentController validates strictly (clean 422s for API clients).
 *  - This observer covers EVERY other writer (seeders, tinker, imports):
 *    a department being saved without exam_category_id gets the audited
 *    fallback category ("exit-exam" — genuine university departments default
 *    to their national exit exam) plus a warning log naming the row.
 *    Hard failure only if no fallback category exists at all.
 */
class DepartmentObserver
{
    /** Per-process memo of Schema::hasColumn results, both directions. */
    private static array $schemaHasColumnCache = [];

    public function saving(Department $department): void
    {
        if ($department->exam_category_id !== null) {
            return;
        }

        // Legacy/test schemas predate exam_category_id — skipping keeps the
        // observer inert there instead of failing every write with an SQL
        // error about the missing column (tests hand-roll minimal tables).
        $table = $department->getTable();
        if (!array_key_exists($table, self::$schemaHasColumnCache)) {
            self::$schemaHasColumnCache[$table] = Schema::hasColumn($table, 'exam_category_id');
        }
        if (!self::$schemaHasColumnCache[$table]) {
            return;
        }

        $fallbackId = static::fallbackCategoryId();

        if ($fallbackId === null) {
            // Pathological: no exam_categories seeded yet. Refuse loudly rather
            // than persist an uncategorized department.
            throw new \RuntimeException(
                'Department "'.$department->name.'" cannot be saved: exam_category_id is '
                .'required but no exam_categories rows exist to fall back on. Seed '
                .'exam categories first (php artisan db:seed --class=DepartmentCategorySeeder).'
            );
        }

        Log::warning('Department saved without exam_category_id — defaulted to exit-exam fallback', [
            'department_name' => $department->name,
            'assigned_exam_category_id' => $fallbackId,
            'hint' => 'Set an explicit exam_category_id, or run DepartmentCategorySeeder for slug-based classification.',
        ]);

        $department->exam_category_id = $fallbackId;
    }

    /** Category id used when a writer omits one — resolved by slug, never id. */
    public static function fallbackCategoryId(): ?int
    {
        return Cache::remember(
            'department_observer_fallback_category_id',
            now()->addHours(6),
            fn () => optional(ExamCategory::where('slug', 'exit-exam')->first())->id
        );
    }
}
