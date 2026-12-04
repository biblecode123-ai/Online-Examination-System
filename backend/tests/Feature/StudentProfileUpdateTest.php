<?php

namespace Tests\Feature;

use App\Models\ExamCategory;
use App\Models\StudentExamPreference;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * /student/profile save contract (frontend useStudentData.handleSubmit):
 *
 *   PUT  /api/v1/profile  { name, email, phone_number, telegram_username,
 *                           department_id, university_id, exam_category_id,
 *                           preferences: ["Grade 12-natural", …] }
 *   GET  /api/v1/profile  → must return everything that was saved,
 *                           including student_exam_preferences.
 *
 * The reported bug: phone / telegram / department / university / category
 * selections do not stick after "✓ Profile updated successfully".
 */
class StudentProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path: BI_SKIP_MIGRATE=1 trusts an already-migrated test DB and
        // isolates each test in a rolled-back transaction.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });

            return;
        }

        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException $e) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL: ' . $e->getMessage());
        } catch (\BadMethodCallException $e) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    private int $deptId;
    private int $univId;

    protected function setUp(): void
    {
        parent::setUp();

        $catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Profile Cat', 'slug' => 'profile-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'Profile College', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->deptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Profile Department', 'college_id' => $collegeId,
            'exam_category_id' => $catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->univId = (int) DB::table('universities')->insertGetId([
            'name_en' => 'Profile University ' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function student(): User
    {
        return User::factory()->create();
    }

    /** The exact payload the profile form builds in useStudentData.handleSubmit. */
    private function formPayload(User $user, array $overrides = []): array
    {
        return $overrides + [
            'name' => $user->name,
            'email' => $user->email,
            'phone_number' => '+251912345678',
            'telegram_username' => 'abel_meka',
            'department_id' => $this->deptId,
            'university_id' => $this->univId,
            'exam_category_id' => DB::table('exam_categories')->value('id'),
            'preferences' => ['Profile Cat'],
        ];
    }

    public function test_put_profile_persists_phone_telegram_department_and_university(): void
    {
        $user = $this->student();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', $this->formPayload($user))
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone_number' => '+251912345678',
            'telegram_username' => 'abel_meka',
            'department_id' => $this->deptId,
            'university_id' => $this->univId,
        ]);
    }

    public function test_get_profile_returns_the_saved_fields(): void
    {
        $user = $this->student();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', $this->formPayload($user))
            ->assertOk();

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/profile');
        $response->assertOk();

        $body = $response->json('data.user') ?? $response->json('user') ?? $response->json();
        $this->assertSame('+251912345678', $body['phone_number'] ?? null, 'GET /profile must return the saved phone number');
        $this->assertSame('abel_meka', $body['telegram_username'] ?? null, 'GET /profile must return the saved telegram username');
        $this->assertEquals($this->deptId, $body['department_id'] ?? null, 'GET /profile must return the saved department');
        $this->assertEquals($this->univId, $body['university_id'] ?? null, 'GET /profile must return the saved university');
    }

    public function test_selected_exam_categories_are_persisted_and_returned(): void
    {
        $user = $this->student();
        $catId = (int) DB::table('exam_categories')->value('id');

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', $this->formPayload($user, ['preferences' => ['Profile Cat']]))
            ->assertOk();

        // NB: assertDatabaseHas' 3rd arg is a connection name, not a message.
        $this->assertDatabaseHas('student_exam_preferences', [
            'student_id' => $user->id,
            'category_id' => $catId,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/profile');
        $response->assertOk();

        $body = $response->json('data.user') ?? $response->json('user') ?? $response->json();
        $names = array_map(
            fn ($row) => $row['category_name'] ?? null,
            $body['student_exam_preferences'] ?? []
        );
        $this->assertContains('Profile Cat', $names, 'GET /profile must return the saved category preference');
    }

    public function test_changing_preferences_replaces_the_previous_selection(): void
    {
        $user = $this->student();
        $secondCatId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Second Profile Cat', 'slug' => 'profile-cat-2-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', $this->formPayload($user, ['preferences' => ['Profile Cat']]))
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/v1/profile', $this->formPayload($user, ['preferences' => ['Second Profile Cat']]))
            ->assertOk();

        $this->assertSame(
            [$secondCatId],
            StudentExamPreference::where('student_id', $user->id)->pluck('category_id')->all(),
            're-selecting categories must replace the old rows, not accumulate duplicates'
        );
    }
}
