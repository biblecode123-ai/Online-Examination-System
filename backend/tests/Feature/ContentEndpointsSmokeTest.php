<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\College;
use App\Models\Course;
use App\Models\Department;
use App\Models\Region;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContentEndpointsSmokeTest extends TestCase
{
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasTable('roles')) {
            $this->createTables();
            $this->seedRoles();
        }

        $this->adminUser = User::whereHas('role', fn ($q) => $q->where('slug', 'admin'))->first()
            ?? $this->createAdminUser();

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
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->string('password');
            $table->string('role')->nullable()->index();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_premium')->default(false);
            $table->boolean('must_change_password')->default(false);
            $table->string('telegram_username')->nullable();
            $table->string('telegram_chat_id')->nullable();
            $table->string('referral_code')->nullable()->unique();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('set null');
        });

        Schema::create('personal_access_tokens', function ($table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('regions', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->timestamps();
        });

        Schema::create('colleges', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('departments', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('college_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('college_id')->references('id')->on('colleges')->onDelete('set null');
        });

        Schema::create('courses', function ($table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('credit_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('region_id')->nullable();
            $table->timestamps();
            $table->foreign('region_id')->references('id')->on('regions')->onDelete('set null');
        });

        Schema::create('chapters', function ($table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->string('name');
            $table->integer('order_index')->default(0);
            $table->text('description')->nullable();
            $table->json('learning_objectives')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('course_id')->references('id')->on('courses')->onDelete('cascade');
        });

        Schema::create('topics', function ($table) {
            $table->id();
            $table->string('topic_name');
            $table->string('name')->nullable();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->integer('order_index')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('sub_topics', function ($table) {
            $table->id();
            $table->unsignedBigInteger('topic_id')->nullable();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
            $table->foreign('topic_id')->references('id')->on('topics')->onDelete('cascade');
        });

        Schema::create('study_materials', function ($table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type')->default('other');
            $table->string('material_type')->default('other');
            $table->string('file_path')->nullable();
            $table->string('material_url')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('file_extension')->nullable();
            $table->bigInteger('file_size')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('chapter_id')->nullable();
            $table->unsignedBigInteger('topic_id')->nullable();
            $table->unsignedBigInteger('sub_topic_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('download_count')->default(0);
            $table->timestamps();
            $table->foreign('course_id')->references('id')->on('courses')->onDelete('set null');
            $table->foreign('chapter_id')->references('id')->on('chapters')->onDelete('set null');
            $table->foreign('topic_id')->references('id')->on('topics')->onDelete('set null');
            $table->foreign('sub_topic_id')->references('id')->on('sub_topics')->onDelete('set null');
            $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
        });

        Schema::create('course_department', function ($table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('department_id');
            $table->timestamps();
            $table->foreign('course_id')->references('id')->on('courses')->onDelete('cascade');
            $table->foreign('department_id')->references('id')->on('departments')->onDelete('cascade');
        });
    }

    // ─── Seeding ─────────────────────────────────────────────────

    private function seedRoles(): void
    {
        $roles = [
            ['id' => 1, 'name' => 'Administrator', 'slug' => 'admin',    'description' => 'Administrator'],
            ['id' => 2, 'name' => 'Student',       'slug' => 'student',  'description' => 'Student'],
            ['id' => 3, 'name' => 'Teacher',       'slug' => 'teacher',  'description' => 'Teacher'],
            ['id' => 4, 'name' => 'Encoder',       'slug' => 'encoder',  'description' => 'Data Encoder'],
        ];

        foreach ($roles as $role) {
            Role::create($role);
        }
    }

    private function createAdminUser(): User
    {
        $adminRole = Role::where('slug', 'admin')->first();
        return User::factory()->create([
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);
    }

    // ─── Tests ───────────────────────────────────────────────────

    /** @test */
    public function study_material_index_includes_relationship_data()
    {
        // Create hierarchy and material
        $region = Region::create(['name' => 'Test Region', 'slug' => 'test-region']);
        $course = Course::create(['name' => 'Smoke Test Course', 'region_id' => $region->id, 'is_active' => true]);
        $chapter = Chapter::create(['course_id' => $course->id, 'name' => 'Smoke Chapter', 'order_index' => 1]);
        $topic = \App\Models\Topic::create(['topic_name' => 'Smoke Topic', 'chapter_id' => $chapter->id, 'course_id' => $course->id]);
        $subTopic = \App\Models\SubTopic::create(['topic_id' => $topic->id, 'name' => 'Smoke SubTopic']);

        $material = StudyMaterial::create([
            'title'       => 'Smoke Test Material',
            'type'        => 'short_note',
            'material_type' => 'pdf',
            'course_id'   => $course->id,
            'chapter_id'  => $chapter->id,
            'topic_id'    => $topic->id,
            'sub_topic_id'=> $subTopic->id,
            'created_by'  => $this->adminUser->id,
            'is_active'   => true,
        ]);

        // Hit the V1 endpoint as admin
        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->getJson('/api/v1/study-materials?per_page=10');

        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data, 'Study materials list should not be empty.');

        $item = collect($data)->firstWhere('id', $material->id);
        $this->assertNotNull($item, 'Created material should appear in the list.');

        // Verify relationship data is loaded
        $this->assertArrayHasKey('course', $item, 'Response must include course relation.');
        $this->assertNotNull($item['course'], 'Course relation must not be null.');
        $this->assertEquals('Smoke Test Course', $item['course']['name'] ?? null,
            'Course name should match.');

        $this->assertArrayHasKey('chapter', $item, 'Response must include chapter relation.');
        $this->assertNotNull($item['chapter'], 'Chapter relation must not be null.');

        $this->assertArrayHasKey('topic', $item, 'Response must include topic relation.');
        $this->assertNotNull($item['topic'], 'Topic relation must not be null.');

        $this->assertArrayHasKey('creator', $item, 'Response must include creator relation.');
        $this->assertNotNull($item['creator'], 'Creator relation must not be null.');
    }

    /** @test */
    public function chapter_index_includes_relationship_data()
    {
        $region = Region::create(['name' => 'Region', 'slug' => 'region']);
        $course = Course::create(['name' => 'Course For Chapters', 'region_id' => $region->id, 'is_active' => true]);

        $chapter = Chapter::create([
            'course_id' => $course->id,
            'name'      => 'Chapter Smoke Test',
            'order_index' => 1,
        ]);

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->getJson('/api/v1/chapters?per_page=10');

        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data, 'Chapters list should not be empty.');

        $item = collect($data)->firstWhere('id', $chapter->id);
        $this->assertNotNull($item, 'Created chapter should appear in the list.');

        // Verify course relation data is loaded
        $this->assertArrayHasKey('course', $item, 'Response must include course relation.');
        $this->assertNotNull($item['course'], 'Course relation must not be null.');
        $this->assertEquals('Course For Chapters', $item['course']['name'] ?? null,
            'Course name should match.');
    }

    /** @test */
    public function course_index_includes_relationship_data()
    {
        $college = College::create(['name' => 'Smoke Test College']);
        $department = Department::create(['name' => 'CS Dept', 'code' => 'CS', 'college_id' => $college->id]);
        $region = Region::create(['name' => 'Course Region', 'slug' => 'course-region']);

        $course = Course::create([
            'name'      => 'Course Smoke Test',
            'region_id' => $region->id,
            'is_active' => true,
        ]);
        $course->departments()->attach($department->id);

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->getJson('/api/v1/courses?per_page=10');

        $response->assertStatus(200);

        $data = $response->json('data');
        $this->assertNotEmpty($data, 'Courses list should not be empty.');

        $item = collect($data)->firstWhere('id', $course->id);
        $this->assertNotNull($item, 'Created course should appear in the list.');

        // Verify departments relation (with nested college) is loaded
        $this->assertArrayHasKey('departments', $item, 'Response must include departments relation.');
        $this->assertNotEmpty($item['departments'], 'Departments should not be empty.');
        $this->assertEquals('CS Dept', $item['departments'][0]['name'] ?? null,
            'Department name should match.');

        // Verify nested college inside department is loaded
        $this->assertArrayHasKey('college', $item['departments'][0] ?? [],
            'Department should include nested college relation.');
        $this->assertEquals('Smoke Test College', $item['departments'][0]['college']['name'] ?? null,
            'College name should match.');

        // Verify region relation is loaded
        $this->assertArrayHasKey('region', $item, 'Response must include region relation.');
        $this->assertNotNull($item['region'], 'Region must not be null.');
        $this->assertEquals('Course Region', $item['region']['name'] ?? null,
            'Region name should match.');
    }
}
