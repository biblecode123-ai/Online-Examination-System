<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;
use Tests\TestCase;

/**
 * Seeder Validation Test
 *
 * Runs all exit exam seeders against a fresh database and asserts that
 * none of them throw SQL constraint errors (e.g. "Field 'created_by'
 * doesn't have a default value").
 *
 * This catches NOT NULL / no-default-value mismatches between seeders
 * and the database schema before they reach production.
 *
 * NOTE: Some migrations use MySQL-specific syntax (MODIFY COLUMN) that
 * fails on SQLite. In CI (MySQL) this works fine. Locally with SQLite,
 * the test skips if migrations can't run.
 */
class SeederValidationTest extends TestCase
{
    private bool $migrationsReady = false;

    /**
     * Exit exam seeders that reference the 'Accounting' department.
     */
    private array $accountingSeeders = [
        \Database\Seeders\Academic\AccountingExitExamSeeder::class,
        \Database\Seeders\Academic\AuditingPrinciplesAndPracticesExitExamSeeder::class,
        \Database\Seeders\Academic\CostAndManagementAccountingExitExamSeeder::class,
        \Database\Seeders\Academic\FinancialAccountingExitExamSeeder::class,
        \Database\Seeders\Academic\FinancialManagementExitExamSeeder::class,
        \Database\Seeders\Academic\FinancialMarketsAndInstitutionsExitExamSeeder::class,
    ];

    /**
     * Exit exam seeders that don't reference any department.
     */
    private array $genericExitSeeders = [
        \Database\Seeders\Academic\AfaanOromoBedExitExamSeeder::class,
        \Database\Seeders\Academic\AfaanOromoExitExamSeeder::class,
        \Database\Seeders\Academic\AgroEconomicsExitExamSeeder::class,
        \Database\Seeders\Academic\BiologyExitExamSeeder::class,
        \Database\Seeders\Academic\ComputerScienceExitExamSeeder::class,
        \Database\Seeders\Academic\EconomicsExitExamSeeder::class,
        \Database\Seeders\Academic\GISExitExamSeeder::class,
        \Database\Seeders\Academic\ITBedExitExamSeeder::class,
        \Database\Seeders\Academic\ITExitExamSeeder::class,
        \Database\Seeders\Academic\InformationSystemExitExamSeeder::class,
        \Database\Seeders\Academic\ManagementExitExamSeeder::class,
        \Database\Seeders\Academic\MarketingExitExamSeeder::class,
        \Database\Seeders\Academic\ChemicalEngineeringModelExamSeeder::class,
    ];

    private array $lawSeeders = [
        \Database\Seeders\Academic\LawExitExamSeeder::class,
    ];

    private array $nursingSeeders = [
        \Database\Seeders\Academic\NursingExitExamSeeder::class,
    ];

    /**
     * Most recently generated exam seeders.
     *
     * These originally wrote to topics columns that do not exist
     * (name, department_id, created_by) and crashed on their first question.
     */
    private array $recentExamSeeders = [
        \Database\Seeders\Academic\CSModelExamOSSECompilerAOCSeeder::class,
        \Database\Seeders\Academic\ExitModel2015Seeder::class,
        \Database\Seeders\Academic\GondarUniversityMockExamSeeder::class,
        \Database\Seeders\Academic\ITModel3rdRoundSeeder::class,
        \Database\Seeders\Academic\ITProjectManagementExitExam2015Seeder::class,
        \Database\Seeders\Academic\InformationAssuranceExitExam2015Seeder::class,
        \Database\Seeders\Academic\InformationSystemsModelExitExamSeeder::class,
        \Database\Seeders\Academic\InternetProgrammingIIExitExam2015Seeder::class,
        \Database\Seeders\Academic\ComputerMaintenanceExitExam2015Seeder::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Try to run all migrations.
        // Some use MySQL-specific MODIFY COLUMN syntax that fails on SQLite.
        // In CI (MySQL) this works; locally (SQLite) the test will skip.
        try {
            $this->artisan('migrate:fresh', ['--force' => true]);
            $this->migrationsReady = true;
        } catch (QueryException) {
            // MySQL-specific DDL (e.g. MODIFY COLUMN) fails on SQLite.
            $this->migrationsReady = false;
        } catch (\BadMethodCallException) {
            // SQLite can't drop foreign keys (you would need to re-create the
            // table) — some migrations do, so the suite skips outside MySQL.
            $this->migrationsReady = false;
        }
    }

    /**
     * Seed the minimum prerequisite data so exit exam seeders can run.
     *
     * The exit exam seeders depend on:
     *  - roles table populated
     *  - a user with id = 1 (for created_by)
     *  - exam_categories with slug = 'exit-exam'
     *  - departments for 'Accounting', 'LLB Law', 'Nursing'
     */
    private function seedPrerequisites(): void
    {
        $now = now();

        // ── Roles ──
        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'teacher', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'name' => 'student', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // ── Users ──
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'Admin User',
            'email' => 'admin@ofijan.com',
            'password' => bcrypt('password'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // ── Role-User pivot ──
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => 'App\Models\User',
            'model_id' => 1,
        ]);

        // ── Exam Categories ──
        DB::table('exam_categories')->insert([
            ['id' => 1, 'name' => 'Exit Exam', 'slug' => 'exit-exam', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'Model Exam', 'slug' => 'model-exam', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'name' => 'Quiz', 'slug' => 'quiz', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 4, 'name' => 'Daily Quiz', 'slug' => 'daily-quiz', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // ── Colleges ──
        if (Schema::hasTable('colleges')) {
            DB::table('colleges')->insert([
                ['id' => 1, 'name' => 'College of Business and Economics', 'code' => 'CBE', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 2, 'name' => 'College of Health Sciences', 'code' => 'CHS', 'created_at' => $now, 'updated_at' => $now],
                ['id' => 3, 'name' => 'College of Law and Governance', 'code' => 'CLG', 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // ── Departments ──
        if (Schema::hasTable('departments')) {
            DB::table('departments')->insert([
                ['id' => 1, 'name' => 'Accounting', 'code' => 'ACCT', 'college_id' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 2, 'name' => 'Nursing', 'code' => 'NURS', 'college_id' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 3, 'name' => 'LLB Law', 'code' => 'LAW', 'college_id' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // ── Courses (just the ones exit seeders reference by id) ──
        if (Schema::hasTable('courses')) {
            DB::table('courses')->insertOrIgnore([
                ['id' => 26, 'code' => 'ACCT-201', 'name' => 'Fundamentals of Accounting I', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 27, 'code' => 'ACCT-202', 'name' => 'Fundamentals of Accounting II', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 34, 'code' => 'NURS-501', 'name' => 'Nursing Exit Exam Preparation', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['id' => 35, 'code' => 'LAW-501', 'name' => 'Law Exit Exam Preparation', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // ── Course-Department pivot ──
        if (Schema::hasTable('course_department')) {
            DB::table('course_department')->insertOrIgnore([
                ['course_id' => 26, 'department_id' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['course_id' => 27, 'department_id' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['course_id' => 34, 'department_id' => 2, 'created_at' => $now, 'updated_at' => $now],
                ['course_id' => 35, 'department_id' => 3, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }

        // ── Dept-ExamCategory pivot ──
        if (Schema::hasTable('dept_exam_category')) {
            DB::table('dept_exam_category')->insertOrIgnore([
                ['department_id' => 1, 'exam_category_id' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['department_id' => 2, 'exam_category_id' => 1, 'created_at' => $now, 'updated_at' => $now],
                ['department_id' => 3, 'exam_category_id' => 1, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    /**
     * Run a seeder and return null on success, or the error message on failure.
     */
    private function runSeederSafely(string $seederClass): ?string
    {
        try {
            $this->seed($seederClass);
            return null; // success
        } catch (\Illuminate\Database\QueryException $e) {
            $msg = $e->getMessage();
            // Extract the most relevant part (first line or SQLSTATE code)
            if (preg_match('/SQLSTATE\[HY000\].*?General error: \d+ (.*?)(?=\(SQL:|$)/s', $msg, $m)) {
                return trim($m[1]);
            }
            return mb_substr($msg, 0, 200);
        } catch (\Exception $e) {
            return get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 200);
        }
    }

    // ──────────────────────────────────────────────
    //  Tests
    // ──────────────────────────────────────────────

    /** @test */
    public function prerequisites_can_be_seeded()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $this->assertDatabaseHas('roles', ['name' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => 1]);
        $this->assertDatabaseHas('exam_categories', ['slug' => 'exit-exam']);
        $this->assertDatabaseHas('departments', ['name' => 'Accounting']);
        $this->assertDatabaseHas('departments', ['name' => 'Nursing']);
        $this->assertDatabaseHas('departments', ['name' => 'LLB Law']);
    }

    /** @test */
    public function accounting_exit_exam_seeders_do_not_throw_constraint_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $failures = [];
        foreach ($this->accountingSeeders as $seeder) {
            $shortName = class_basename($seeder);
            $error = $this->runSeederSafely($seeder);
            if ($error !== null) {
                $failures[] = "{$shortName}: {$error}";
            }
        }

        if (!empty($failures)) {
            $this->fail("Accounting exit exam seeders failed:\n  " . implode("\n  ", $failures));
        }

        // All passed
        $this->assertTrue(true);
    }

    /** @test */
    public function generic_exit_exam_seeders_do_not_throw_constraint_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $failures = [];
        foreach ($this->genericExitSeeders as $seeder) {
            $shortName = class_basename($seeder);
            $error = $this->runSeederSafely($seeder);
            if ($error !== null) {
                $failures[] = "{$shortName}: {$error}";
            }
        }

        if (!empty($failures)) {
            $this->fail("Generic exit exam seeders failed:\n  " . implode("\n  ", $failures));
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function law_exit_exam_seeder_does_not_throw_constraint_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $error = $this->runSeederSafely(\Database\Seeders\Academic\LawExitExamSeeder::class);
        if ($error !== null) {
            $this->fail("LawExitExamSeeder: {$error}");
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function nursing_exit_exam_seeder_does_not_throw_constraint_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $error = $this->runSeederSafely(\Database\Seeders\Academic\NursingExitExamSeeder::class);
        if ($error !== null) {
            $this->fail("NursingExitExamSeeder: {$error}");
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function chemical_engineering_seeder_does_not_throw_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        // This seeder uses require(base_path('questions_array.php'))
        // which must be a valid PHP file returning an array.
        $seeder = \Database\Seeders\Academic\ChemicalEngineeringModelExamSeeder::class;
        $error = $this->runSeederSafely($seeder);
        if ($error !== null) {
            $this->fail("ChemicalEngineeringModelExamSeeder: {$error}");
        }

        $this->assertTrue(true);
    }

    /** @test */
    public function recent_exam_seeders_do_not_throw_constraint_errors()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $failures = [];
        foreach ($this->recentExamSeeders as $seeder) {
            $shortName = class_basename($seeder);
            $error = $this->runSeederSafely($seeder);
            if ($error !== null) {
                $failures[] = "{$shortName}: {$error}";
            }
        }

        if (!empty($failures)) {
            $this->fail("Recent exam seeders failed:\n  " . implode("\n  ", $failures));
        }

        // All passed
        $this->assertTrue(true);
    }

    /** @test */
    public function all_exit_exam_seeders_complete_without_query_exceptions()
    {
        if (!$this->migrationsReady) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        }

        $this->seedPrerequisites();

        $allSeeders = array_merge(
            $this->accountingSeeders,
            $this->genericExitSeeders,
            $this->lawSeeders,
            $this->nursingSeeders,
        );

        $failures = [];
        $successes = [];

        foreach ($allSeeders as $seeder) {
            $shortName = class_basename($seeder);
            $error = $this->runSeederSafely($seeder);
            if ($error !== null) {
                $failures[] = "{$shortName}: {$error}";
            } else {
                $successes[] = $shortName;
            }
        }

        $message = sprintf(
            "Passed: %d / %d seeders\n  ✅ %s\n",
            count($successes),
            count($allSeeders),
            implode(', ', $successes)
        );

        if (!empty($failures)) {
            $message .= "  ❌ Failed:\n  " . implode("\n  ", $failures);
            $this->fail($message);
        }

        // All passed
        $this->assertTrue(true, $message);
    }
}
