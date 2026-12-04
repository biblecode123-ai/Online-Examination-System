<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ExamCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Contract tests for GET /api/v1/exam-categories — the endpoint that drives
 * every category-tab surface in the frontend (Exams page, Short Notes,
 * Blueprint, the department pickers, Tutorial Package scoping).
 *
 * The tabs silently lose a category when it disappears from this endpoint
 * while departments still reference it. This suite pins the contract:
 *
 *   1. Completeness — every exam_category_id referenced by departments
 *      (including soft-deleted departments) is present in the listing.
 *   2. Delete guard — DELETE of a referenced category is refused (409), so a
 *      deletion can never uncategorize departments behind the tabs' back
 *      (the FK is nullOnDelete, so an unguarded delete would do exactly that).
 *   3. Cache coherence — deleting an unreferenced category removes it from
 *      the tabs immediately (the 5-minute index cache is busted on delete).
 */
class ExamCategoryTabsContractTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('exam_categories')) {
            $this->createTables();
            $this->seedRoles();
        }

        // The index caches its listing for 5 minutes; a leftover cache from a
        // previous test (same process) would leak rows across rollbacks.
        Cache::flush();

        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    // ─── Table Creation ──────────────────────────────────────────

    private function createTables(): void
    {
        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_premium')->default(false);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('exam_categories', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('category_name')->nullable();
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('departments', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('abbreviation')->nullable();
            $table->unsignedBigInteger('college_id')->nullable();
            $table->unsignedBigInteger('exam_category_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Minimal exams table: the index endpoint withCount('exams') on it.
        Schema::create('exams', function ($table) {
            $table->id();
            $table->string('exam_title');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function seedRoles(): void
    {
        Role::create(['id' => 1, 'name' => 'Administrator', 'slug' => 'admin']);
        Role::create(['id' => 2, 'name' => 'Student', 'slug' => 'student']);
    }

    // ─── Helpers ─────────────────────────────────────────────────

    private function makeAdmin(): User
    {
        return User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_' . uniqid() . '@ofijan.com',
            'password' => bcrypt('password'),
            'role_id'  => 1,
        ]);
    }

    private function makeStudent(): User
    {
        return User::create([
            'name'     => 'Student User',
            'email'    => 'student_' . uniqid() . '@ofijan.com',
            'password' => bcrypt('password'),
            'role_id'  => 2,
        ]);
    }

    private function makeCategory(string $name, string $slug): ExamCategory
    {
        return ExamCategory::create([
            'name'          => $name,
            'category_name' => $name,
            'slug'          => $slug,
        ]);
    }

    private function makeDepartment(string $name, int $examCategoryId): Department
    {
        return Department::create([
            'name'             => $name,
            'exam_category_id' => $examCategoryId,
        ]);
    }

    // ─── Tests ───────────────────────────────────────────────────

    /** @test */
    public function index_returns_every_category_that_departments_reference()
    {
        $exit   = $this->makeCategory('Exit Exam', 'exit-exam');
        $coc    = $this->makeCategory('COC', 'coc');
        $grade8 = $this->makeCategory('Grade 8', 'grade-8');

        $cs = $this->makeDepartment('Computer Science', $exit->id);
        $acc = $this->makeDepartment('Accounting', $coc->id);
        $math = $this->makeDepartment('Mathematics', $grade8->id);

        // A soft-deleted department still pins its category: the tabs must
        // keep showing it so the department can be restored coherently.
        $math->delete();

        $response = $this->getJson('/api/v1/exam-categories');

        $response->assertStatus(200);

        $data = collect($response->json('data'));
        $this->assertNotEmpty($data);

        // Every category referenced by any department row (trashed included)
        // must be present — this is the property a stray delete breaks.
        foreach (Department::withTrashed()->get() as $department) {
            $this->assertContains(
                (int) $department->exam_category_id,
                $data->pluck('id')->map(fn ($id) => (int) $id)->all(),
                "Category of department '{$department->name}' is missing from /exam-categories."
            );
        }

        // And the labels the tabs render must be the real names.
        $namesById = $data->pluck('name', 'id');
        $this->assertEquals('Exit Exam', $namesById[$cs->exam_category_id]);
        $this->assertEquals('COC', $namesById[$acc->exam_category_id]);
        $this->assertEquals('Grade 8', $namesById[$math->exam_category_id]);
    }

    /** @test */
    public function destroy_is_refused_while_departments_reference_the_category()
    {
        $category = $this->makeCategory('Exit Exam', 'exit-exam');
        $this->makeDepartment('Computer Science', $category->id);

        // Regression guard: the FK is nullOnDelete, so an unguarded delete
        // would silently uncategorize every referencing department and drop
        // the category from every tab surface.
        $response = $this->actingAs($this->makeAdmin(), 'sanctum')
            ->deleteJson("/api/v1/exam-categories/{$category->id}");

        $response->assertStatus(409);
        $this->assertEquals(1, $response->json('referencing_departments'));

        // The category survived, and the tabs still serve it.
        $this->assertDatabaseHas('exam_categories', ['id' => $category->id]);
        $data = collect($this->getJson('/api/v1/exam-categories')->json('data'));
        $this->assertContains($category->id, $data->pluck('id')->all());
    }

    /** @test */
    public function destroy_is_refused_even_when_only_soft_deleted_departments_reference_it()
    {
        $category = $this->makeCategory('COC', 'coc');
        $this->makeDepartment('Accounting', $category->id)->delete();

        // destroy() counts references withTrashed() — restoring the department
        // must not land on a vanished category.
        $response = $this->actingAs($this->makeAdmin(), 'sanctum')
            ->deleteJson("/api/v1/exam-categories/{$category->id}");

        $response->assertStatus(409);
        $this->assertDatabaseHas('exam_categories', ['id' => $category->id]);
    }

    /** @test */
    public function destroy_unreferenced_category_is_removed_and_leaves_the_tabs_immediately()
    {
        $referenced = $this->makeCategory('Exit Exam', 'exit-exam');
        $this->makeDepartment('Computer Science', $referenced->id);

        $orphan = $this->makeCategory('Orphan Category', 'orphan-category');

        // Warm the 5-minute index cache so this test proves the bust, not a
        // cold read.
        $this->getJson('/api/v1/exam-categories')->assertStatus(200);

        $response = $this->actingAs($this->makeAdmin(), 'sanctum')
            ->deleteJson("/api/v1/exam-categories/{$orphan->id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('exam_categories', ['id' => $orphan->id]);

        // The cached listing must reflect the delete immediately (the delete
        // busts exam_categories_index_*), while the referenced one stays.
        $data = collect($this->getJson('/api/v1/exam-categories')->json('data'));
        $this->assertNotContains($orphan->id, $data->pluck('id')->all());
        $this->assertContains($referenced->id, $data->pluck('id')->all());
    }

    /** @test */
    public function destroy_requires_an_authenticated_staff_role()
    {
        $category = $this->makeCategory('Exit Exam', 'exit-exam');

        // Anonymous → 401.
        $this->deleteJson("/api/v1/exam-categories/{$category->id}")
            ->assertStatus(401);

        // Non-staff → 403.
        $this->actingAs($this->makeStudent(), 'sanctum')
            ->deleteJson("/api/v1/exam-categories/{$category->id}")
            ->assertStatus(403);

        $this->assertDatabaseHas('exam_categories', ['id' => $category->id]);
    }

    /** @test */
    public function store_and_update_leave_the_tabs_immediately_fresh()
    {
        // Warm the 5-minute index cache so the mutations must genuinely bust
        // it for these assertions to pass.
        $this->getJson('/api/v1/exam-categories')->assertStatus(200);

        $response = $this->actingAs($this->makeAdmin(), 'sanctum')
            ->postJson('/api/v1/exam-categories', [
                'name' => 'Brand New Category',
                'description' => 'Created from the CMS',
            ]);

        $response->assertStatus(201);
        $newId = $response->json('data.id');

        // The cached listing must serve the new category immediately (the
        // create busts the per-source index cache), not after the TTL.
        $data = collect($this->getJson('/api/v1/exam-categories')->json('data'));
        $this->assertContains($newId, $data->pluck('id')->all());

        // Rename via update: the cached listing must reflect it immediately.
        $rename = $this->actingAs($this->makeAdmin(), 'sanctum')
            ->putJson("/api/v1/exam-categories/{$newId}", ['name' => 'Renamed Category']);
        $rename->assertStatus(200);

        $data = collect($this->getJson('/api/v1/exam-categories')->json('data'));
        $this->assertContains('Renamed Category', $data->pluck('name')->all());
        $this->assertNotContains('Brand New Category', $data->pluck('name')->all());
    }
}
