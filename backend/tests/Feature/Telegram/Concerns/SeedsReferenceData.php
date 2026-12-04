<?php

namespace Tests\Feature\Telegram\Concerns;

use App\Models\ExamCategory;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

/**
 * Guarantees the reference rows the Telegram fixtures depend on:
 *
 *  - roles (UserFactory admin/student states + the role:admin middleware
 *    return 404 rather than 403 when the role row is missing);
 *  - exam_categories (DepartmentObserver requires a fallback category for
 *    every created Department; the canonical slug/name taxonomy below is
 *    copied from the DepartmentCategorySeeder NAMES constant).
 *
 * Seeding runs only when the target database lacks the rows, so a
 * pre-populated database (the restored dev snapshot) is never modified.
 */
trait SeedsReferenceData
{
    /** Canonical taxonomy: slug => display name (DepartmentCategorySeeder::NAMES). */
    private const EXAM_CATEGORIES = [
        'grade-6'          => 'Grade 6',
        'grade-8'          => 'Grade 8',
        'grade-12-natural' => 'Grade 12-natural',
        'grade-12-social'  => 'Grade 12-social',
        'exit-exam'        => 'Exit Exam',
        'job-exam'         => 'Job Exam',
        'gat'              => 'GAT',
        'real-exam'        => 'Real Exam',
        'quiz'             => 'Quiz',
        'model-exam'       => 'Model Exam',
        'coc'              => 'COC',
        'freshman-exam'    => 'Freshman Exam',
    ];

    protected function seedReferenceData(): void
    {
        if (! DB::table('roles')->exists()) {
            $this->seed(RolesAndPermissionsSeeder::class);
        }

        if (! DB::table('exam_categories')->exists()) {
            foreach (self::EXAM_CATEGORIES as $slug => $name) {
                ExamCategory::firstOrCreate(['slug' => $slug], ['name' => $name]);
            }
        }
    }
}
