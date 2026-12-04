<?php

namespace Database\Seeders;

use App\Models\College;
use App\Models\Department;
use App\Models\ExamCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds Madda Walabu University (MWU) departments linked to their colleges/schools.
 */
class DepartmentSeeder extends Seeder
{
    /**
     * MWU departments grouped by parent college/school name:
     * [collegeName => [departmentName => abbreviation]].
     *
     * @var array<string, array<string, string>>
     */
    public const DEPARTMENTS_BY_COLLEGE = [
        'College of Agriculture and Natural Resources' => [
            'Agricultural Economics' => 'AgEc',
            'Animal Science' => 'AnSc',
            'Biodiversity Conservation and Ecotourism' => 'BCE',
            'Forestry' => 'FOR',
            'Natural Resource Management' => 'NRM',
            'Plant Science' => 'PlSc',
            'Rural Development and Agricultural Extension' => 'RDAE',
        ],
        'College of Business and Economics' => [
            'Accounting and Finance' => 'ACFN',
            'Economics' => 'ECON',
            'Management' => 'MGMT',
            'Marketing Management' => 'MKTM',
            'Tourism and Hotel Management' => 'THM',
            'Business Education' => 'BUED',
        ],
        'College of Computing' => [
            'Computer Science' => 'CS',
            'Information Science' => 'ISc',
            'Information Systems' => 'IS',
            'Information Technology' => 'IT',
        ],
        'College of Education and Behavioral Sciences' => [
            'Educational Planning and Management' => 'EdPM',
            'Psychology' => 'PSYC',
            'Adult Education and Community Development' => 'AECD',
            'Early Childhood Care and Education' => 'ECCE',
        ],
        'College of Engineering' => [
            'Architecture' => 'ARCH',
            'Civil Engineering' => 'CE',
            'Construction Technology and Management' => 'CoTM',
            'Electrical and Computer Engineering' => 'ECE',
            'Engineering Drawing and Design' => 'EDD',
            'Mechanical Engineering' => 'ME',
            'Survey Engineering' => 'SURV',
            'Water Resources and Irrigation Engineering' => 'WRIE',
        ],
        'College of Natural and Computational Sciences' => [
            'Biology' => 'BIOL',
            'Chemistry' => 'CHEM',
            'Environmental Science' => 'ENVS',
            'Mathematics' => 'MATH',
            'Physics' => 'PHYS',
            'Sport Science' => 'SPSC',
            'Statistics' => 'STAT',
        ],
        'College of Social Sciences and Humanities' => [
            'Afaan Oromo and Literature' => 'AFOL',
            'Amharic Language and Literature' => 'AMLL',
            'Civics and Ethical Education' => 'CEED',
            'English Language and Literature' => 'ENLL',
            'Geography and Environmental Studies' => 'GeES',
            'Geographic Information Systems and Land Resource Management' => 'GISLRM',
            'History and Heritage Management' => 'HHM',
            'Journalism and Communication' => 'JOCO',
            'Sociology' => 'SOCI',
        ],
        'School of Health Sciences' => [
            'Nursing' => 'NURS',
            'Midwifery' => 'MIDW',
            'Public Health' => 'PH',
            'Medical Laboratory Science' => 'MLS',
        ],
        'School of Medicine' => [
            'Medicine' => 'MED',
        ],
        'School of Law' => [
            'Law' => 'LAW',
        ],
    ];

    public function run(): void
    {
        $defaultCategoryId = $this->resolveDefaultCategoryId();
        $seededCount = 0;

        DB::transaction(function () use ($defaultCategoryId, &$seededCount): void {
            foreach (self::DEPARTMENTS_BY_COLLEGE as $collegeName => $departments) {
                $college = $this->resolveCollege($collegeName);

                foreach ($departments as $departmentName => $abbreviation) {
                    $department = Department::withTrashed()->firstOrNew([
                        'name' => $departmentName,
                        'college_id' => $college->id,
                    ]);

                    $department->abbreviation = $abbreviation;
                    if ($department->exam_category_id === null && $defaultCategoryId !== null) {
                        $department->exam_category_id = $defaultCategoryId;
                    }
                    $department->deleted_at = null;
                    $department->save();

                    $seededCount++;
                }
            }
        });

        $this->command?->info("Seeded {$seededCount} Madda Walabu University departments.");
    }

    private function resolveCollege(string $collegeName): College
    {
        $college = College::withTrashed()->firstOrNew(['name' => $collegeName]);

        if (! $college->exists || $college->trashed()) {
            $college->abbreviation ??= CollegeSeeder::COLLEGES[$collegeName] ?? null;
            $college->deleted_at = null;
            $college->save();
        }

        return $college;
    }

    /**
     * DepartmentObserver requires exam_category_id to resolve (defaulting to 'exit-exam').
     * Ensure that category exists on a fresh database so standalone seeding succeeds.
     */
    private function resolveDefaultCategoryId(): ?int
    {
        if (! Schema::hasColumn('departments', 'exam_category_id') || ! Schema::hasTable('exam_categories')) {
            return null;
        }

        $category = ExamCategory::firstOrCreate(
            ['slug' => 'exit-exam'],
            [
                'name' => 'Exit Exam',
                'description' => 'Exit Exam category',
            ]
        );

        Cache::forget('department_observer_fallback_category_id');

        return $category->id;
    }
}
