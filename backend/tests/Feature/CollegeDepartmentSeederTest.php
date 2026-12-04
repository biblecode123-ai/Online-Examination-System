<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Department;
use Database\Seeders\CollegeSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DepartmentSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CollegeDepartmentSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('department_observer_fallback_category_id');

        if (DB::getDriverName() === 'sqlite' && config('database.connections.sqlite.database') === ':memory:') {
            Schema::dropIfExists('departments');
            Schema::dropIfExists('colleges');
            Schema::dropIfExists('exam_categories');

            Schema::create('exam_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_real_exam')->default(false);
                $table->text('encrypted_name')->nullable();
                $table->text('encrypted_description')->nullable();
                $table->timestamps();
            });

            Schema::create('colleges', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('abbreviation')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });

            Schema::create('departments', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('abbreviation')->nullable();
                $table->foreignId('college_id')->constrained('colleges')->cascadeOnDelete();
                $table->foreignId('exam_category_id')->nullable()->constrained('exam_categories')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        } else {
            $this->artisan('migrate:fresh', ['--force' => true]);
        }
    }

    public function test_database_seeder_creates_all_mwu_colleges_schools_and_departments(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(10, College::count());
        $this->assertSame(51, Department::count());

        foreach (DepartmentSeeder::DEPARTMENTS_BY_COLLEGE as $collegeName => $departments) {
            $college = College::where('name', $collegeName)->first();
            $this->assertNotNull($college, "Missing college/school: {$collegeName}");
            $this->assertSame(CollegeSeeder::COLLEGES[$collegeName], $college->abbreviation);
            $this->assertSame(
                count($departments),
                $college->departments()->count(),
                "Department count mismatch for {$collegeName}"
            );

            foreach ($departments as $departmentName => $abbreviation) {
                $department = Department::where('name', $departmentName)
                    ->where('college_id', $college->id)
                    ->first();

                $this->assertNotNull($department, "Missing department '{$departmentName}' under '{$collegeName}'");
                $this->assertSame($abbreviation, $department->abbreviation);
                $this->assertNotNull($department->exam_category_id);
            }
        }
    }

    public function test_seeders_are_idempotent_and_restore_soft_deleted_records(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(10, College::count());
        $this->assertSame(51, Department::count());

        $college = College::where('name', 'School of Law')->firstOrFail();
        $department = Department::where('name', 'Law')->firstOrFail();
        $department->delete();
        $college->delete();

        $this->assertSoftDeleted('colleges', ['id' => $college->id]);
        $this->assertSoftDeleted('departments', ['id' => $department->id]);

        $this->seed(DepartmentSeeder::class);

        $this->assertSame(10, College::count());
        $this->assertSame(51, Department::count());
        $this->assertDatabaseHas('colleges', ['id' => $college->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('departments', ['id' => $department->id, 'deleted_at' => null]);
    }
}
