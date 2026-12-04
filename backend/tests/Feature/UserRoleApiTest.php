<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserRoleApiTest extends TestCase
{
    protected User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        // SQLite :memory: is recreated per app bootstrap;
        // re-create tables and seed each time (fast on in-memory).
        if (!Schema::hasTable('roles')) {
            $this->createTables();
            $this->seedRoles();
        }

        // Re-fetch or re-create admin user (may have been rolled back or DB recreated)
        $this->adminUser = User::whereHas('role', fn ($q) => $q->where('slug', 'admin'))->first()
            ?? $this->createAdminUser();

        // Wrap each test in a transaction for isolation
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

        Schema::create('promoter_profiles', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('promoter_code')->unique();
            $table->decimal('commission_rate', 5, 2)->default(10.00);
            $table->string('status')->default('active');
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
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
            ['id' => 5, 'name' => 'Promoter',      'slug' => 'promoter', 'description' => 'Affiliate promoter'],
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

    /**
     * @dataProvider allRolesProvider
     */
    public function test_store_returns_correct_role_for_each_role(string $role)
    {
        $email = "store_{$role}_" . uniqid() . "@example.com";

        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => "Store Test {$role}",
            'email'    => $email,
            'password' => 'Password@123',
            'role'     => $role,
        ]);

        // Store endpoints return 201 for newly created resources
        $response->assertStatus(201);

        $returnedRole = $response->json('data.role');

        $this->assertNotNull($returnedRole, "Role for '{$role}' must not be null.");
        $this->assertEquals($role, $returnedRole, "Role for '{$role}' must exactly match.");

        // For non-student roles, explicitly verify they didn't fall back to 'student'
        if ($role !== 'student') {
            $this->assertNotEquals('student', $returnedRole,
                "Role '{$role}' must not fall back to 'student'.");
        }
    }

    public static function allRolesProvider(): array
    {
        return [
            'admin'    => ['admin'],
            'promoter' => ['promoter'],
            'teacher'  => ['teacher'],
            'encoder'  => ['encoder'],
            'student'  => ['student'],
        ];
    }

    public function test_store_response_contains_complete_user_structure()
    {
        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'Structure Test User',
            'email'    => 'structure_' . uniqid() . '@example.com',
            'password' => 'Password@123',
            'role'     => 'teacher',
        ]);

        $response->assertStatus(201);

        $data = $response->json('data');

        // Assert the core fields that should always be present in a store response
        $this->assertArrayHasKey('id', $data, 'Response must include id.');
        $this->assertArrayHasKey('name', $data, 'Response must include name.');
        $this->assertArrayHasKey('email', $data, 'Response must include email.');
        $this->assertArrayHasKey('role', $data, 'Response must include role.');
        $this->assertArrayHasKey('is_active', $data, 'Response must include is_active.');
        $this->assertArrayHasKey('created_at', $data, 'Response must include created_at.');
        $this->assertArrayHasKey('updated_at', $data, 'Response must include updated_at.');

        // Verify types and values
        $this->assertIsInt($data['id']);
        $this->assertEquals('Structure Test User', $data['name']);
        $this->assertEquals('teacher', $data['role']);
        $this->assertTrue($data['is_active']);
    }

    public function test_store_validation_invalid_role_returns_422()
    {
        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'Invalid Role User',
            'email'    => 'invalid_role_' . uniqid() . '@example.com',
            'password' => 'Password@123',
            'role'     => 'superadmin',  // Not a valid role
        ]);

        $response->assertStatus(422);
    }

    public function test_store_validation_missing_required_fields_returns_422()
    {
        // Missing name
        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'email'    => 'missing_name_' . uniqid() . '@example.com',
            'password' => 'Password@123',
            'role'     => 'student',
        ]);

        $response->assertStatus(422);

        // Missing role
        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'Missing Role',
            'email'    => 'missing_role_' . uniqid() . '@example.com',
            'password' => 'Password@123',
        ]);

        $response->assertStatus(422);
    }

    public function test_store_duplicate_email_returns_422()
    {
        $email = 'duplicate_' . uniqid() . '@example.com';

        // Create the first user
        $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'First User',
            'email'    => $email,
            'password' => 'Password@123',
            'role'     => 'student',
        ])->assertStatus(201);

        // Try creating a second user with the same email
        $response = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'Second User',
            'email'    => $email,
            'password' => 'Password@123',
            'role'     => 'student',
        ]);

        $response->assertStatus(422);
    }

    public function test_show_user_returns_correct_role()
    {
        // Create a teacher user via API
        $createResponse = $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
            'name'     => 'Show Test Teacher',
            'email'    => 'show_teacher_' . uniqid() . '@example.com',
            'password' => 'Password@123',
            'role'     => 'teacher',
        ]);

        $createResponse->assertStatus(201);
        $userId = $createResponse->json('data.id');
        $this->assertNotNull($userId);

        // Fetch the same user via show endpoint
        $showResponse = $this->actingAs($this->adminUser, 'sanctum')->getJson("/api/users/{$userId}");

        $showResponse->assertStatus(200);

        $returnedRole = $showResponse->json('data.role');
        $this->assertNotNull($returnedRole, "Role from show endpoint must not be null.");
        $this->assertNotEquals('student', $returnedRole, "Role from show endpoint must not be 'student'.");
        $this->assertEquals('teacher', $returnedRole, "Show endpoint must return 'teacher' role.");
    }

    public function test_user_list_returns_correct_roles()
    {
        $createdEmails = [];
        $nonStudentRoles = ['admin', 'teacher', 'encoder', 'promoter'];

        foreach ($nonStudentRoles as $role) {
            $email = "list_{$role}_" . uniqid() . "@example.com";
            $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
                'name'     => "List {$role}",
                'email'    => $email,
                'password' => 'Password@123',
                'role'     => $role,
            ])->assertStatus(201);

            $createdEmails[$role] = $email;
        }

        $response = $this->actingAs($this->adminUser, 'sanctum')->getJson('/api/users?per_page=50');

        $response->assertStatus(200);

        foreach ($createdEmails as $role => $email) {
            $userData = collect($response->json('data'))->firstWhere('email', $email);

            $this->assertNotNull($userData, "User '{$email}' ({$role}) should appear in the listing.");
            $this->assertEquals($role, $userData['role'] ?? null,
                "User '{$email}' should have role '{$role}' in listing, got '" . ($userData['role'] ?? 'null') . "'.");
        }
    }

    public function test_admin_users_endpoint_returns_correct_roles()
    {
        $createdEmails = [];
        $nonStudentRoles = ['admin', 'teacher', 'encoder', 'promoter'];

        foreach ($nonStudentRoles as $role) {
            $email = "adminlist_{$role}_" . uniqid() . "@example.com";
            $this->actingAs($this->adminUser, 'sanctum')->postJson('/api/users', [
                'name'     => "AdminList {$role}",
                'email'    => $email,
                'password' => 'Password@123',
                'role'     => $role,
            ])->assertStatus(201);

            $createdEmails[$role] = $email;
        }

        $response = $this->actingAs($this->adminUser, 'sanctum')->getJson('/api/admin/users?limit=50');

        $response->assertStatus(200);

        foreach ($createdEmails as $role => $email) {
            $userData = collect($response->json('data'))->firstWhere('email', $email);

            $this->assertNotNull($userData, "User '{$email}' ({$role}) should appear in admin listing.");

            $returnedRole = $userData['role'] ?? null;
            $this->assertNotNull($returnedRole, "Role for '{$email}' ({$role}) must not be null in admin listing.");
            $this->assertNotEquals('student', $returnedRole,
                "Role for '{$email}' ({$role}) must not fall back to 'student' in admin listing.");
            $this->assertEquals($role, $returnedRole,
                "User '{$email}' should have role '{$role}' in admin listing, got '{$returnedRole}'.");
        }
    }

    public function test_admin_users_counts_include_all_roles()
    {
        $response = $this->actingAs($this->adminUser, 'sanctum')->getJson('/api/admin/users?limit=10');

        $response->assertStatus(200);

        $counts = $response->json('counts');

        $this->assertNotNull($counts, "Response must include role counts.");

        $expectedKeys = ['admin', 'encoder', 'student', 'teacher', 'promoter'];
        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey($key, (array) $counts,
                "Counts must include '{$key}' key. Got: " . json_encode(array_keys((array) $counts)));
        }
    }
}
