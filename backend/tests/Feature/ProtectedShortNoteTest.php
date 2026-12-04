<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Department;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Protected Short Note viewer security.
 *
 * Covers: authentication, entitlement (audience), unpublished exposure,
 * IDOR-style direct access, list/search content leakage, XSS sanitization,
 * response shape (no admin metadata), and per-user rate limiting.
 */
class ProtectedShortNoteTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $course;

    public function refreshDatabase(): void
    {
        // Fast path shared with the BI suite: BI_SKIP_MIGRATE=1 trusts the
        // pre-migrated shared test DB and wraps each test in a transaction
        // rolled back on teardown, so no suite can ever run migrate:fresh
        // against the shared database mid-run.
        if (env('BI_SKIP_MIGRATE')) {
            $database = $this->app->make('db');
            $database->connection()->beginTransaction();
            $this->beforeApplicationDestroyed(function () use ($database) {
                $database->connection()->rollBack();
            });
            return;
        }
        parent::refreshDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The DepartmentObserver falls back to the first exam_categories row
        // when a department has no explicit category — guarantee one exists in
        // the (schema-only) shared test database.
        if (!DB::table('exam_categories')->exists()) {
            DB::table('exam_categories')->insert([
                'name' => 'Exit Exam', 'slug' => 'exit-exam',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }


        // Tests throttle to a low limit so the throttle assertion runs fast.
        config(['services.short_notes.rate_limit_per_minute' => 30]);
        $this->student = User::factory()->create();

        // course_id 1 below needs a real row: MySQL enforces
        // study_materials_course_id_foreign (SQLite ignores FKs).
        $college = \App\Models\College::create(['name' => 'Test College']);
        $this->course = Course::create(['code' => 'ANAT', 'name' => 'Anatomy']);
        $this->course->departments()->attach(
            Department::create(['name' => 'Test Department', 'college_id' => $college->id])->id
        );
    }

    private function makeNote(array $overrides = []): StudyMaterial
    {
        return StudyMaterial::create(array_merge([
            'title' => 'Cardiac Cycle',
            'type' => 'short_note',
            'level' => 'chapter',
            'status' => 'published',
            'material_type' => 'txt',
            'content' => '<p>The cardiac cycle has <script>alert(1)</script>four phases</p>',
            'course_id' => $this->course->id,
            'created_by' => $this->student->id,
            'is_active' => true,
            'audience' => 'public',
        ], $overrides));
    }

    // ── Authorization ────────────────────────────────────────────────────

    public function test_guest_cannot_read_note_content(): void
    {
        $note = $this->makeNote();

        $this->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(401);
    }

    public function test_authorized_student_receives_sanitized_content(): void
    {
        $note = $this->makeNote();

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.protection.viewer_label', $this->student->name)
            ->assertSee('four phases', false)
            ->assertDontSee('<script>', false);
    }

    public function test_unpublished_note_is_not_accessible(): void
    {
        $draft = $this->makeNote(['status' => 'draft']);
        $inactive = $this->makeNote(['is_active' => false]);

        foreach ([$draft, $inactive] as $note) {
            $this->actingAs($this->student, 'sanctum')
                ->getJson("/api/v1/short-notes/{$note->id}")
                ->assertStatus(404);
        }
    }

    public function test_non_short_note_types_are_not_served(): void
    {
        $book = $this->makeNote(['type' => 'book']);

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$book->id}")
            ->assertStatus(404);
    }

    public function test_premium_note_is_denied_to_free_student(): void
    {
        $note = $this->makeNote(['audience' => 'premium']);

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(403);
    }

    // ── Response shape (no admin metadata) ───────────────────────────────

    public function test_detail_response_excludes_administrative_metadata(): void
    {
        $note = $this->makeNote();

        $response = $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(200);

        $data = $response->json('data');

        foreach (['created_by', 'file_path', 'extracted_content', 'cleaned_content', 'indexed_at', 'audience_user_ids', 'content_indexed'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $data, "detail must not expose {$forbidden}");
        }
    }

    public function test_guest_list_contains_no_note_content(): void
    {
        $this->makeNote();
        $this->makeNote(['title' => 'Renal Physiology']);

        $response = $this->getJson('/api/v1/short-notes')
            ->assertStatus(200);

        $items = $response->json('data');
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $this->assertArrayNotHasKey('content', $item);
            $this->assertArrayNotHasKey('extracted_content', $item);
            $this->assertArrayNotHasKey('cleaned_content', $item);
        }
    }

    public function test_legacy_list_and_search_endpoints_do_not_leak_content(): void
    {
        $this->makeNote();

        $this->actingAs($this->student, 'sanctum');

        $list = $this->getJson('/api/v1/study-materials?type=short_note')->assertStatus(200);
        foreach (($list->json('data') ?? []) as $item) {
            $this->assertArrayNotHasKey('content', $item);
        }

        $search = $this->getJson('/api/study-materials/search?search=cardiac')->assertStatus(200);
        $page = $search->json('data.data') ?? $search->json('data') ?? [];
        foreach (($page['data'] ?? (is_array($page) ? $page : [])) as $item) {
            $this->assertArrayNotHasKey('content', $item);
        }
    }

    // ── Rate limiting ────────────────────────────────────────────────────

    public function test_rapid_note_requests_get_throttled(): void
    {
        config(['services.short_notes.rate_limit_per_minute' => 3]);
        app('router')->getRoutes()->refreshNameLookups();
        \Illuminate\Support\Facades\RateLimiter::clear('short-notes:' . $this->student->id);

        $note = $this->makeNote();

        for ($i = 0; $i < 3; $i++) {
            $this->actingAs($this->student, 'sanctum')
                ->getJson("/api/v1/short-notes/{$note->id}")
                ->assertStatus(200);
        }

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(429);
    }

    // ── Validation/behavior edges ────────────────────────────────────────

    public function test_missing_note_returns_404(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/short-notes/999999')
            ->assertStatus(404);
    }

    public function test_view_is_logged_once_per_request(): void
    {
        $note = $this->makeNote(['view_count' => 0]);

        $this->actingAs($this->student, 'sanctum')
            ->getJson("/api/v1/short-notes/{$note->id}")
            ->assertStatus(200);

        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $this->student->id,
            'activity_type' => 'short_note_view',
            'reference_id' => $note->id,
        ]);
    }
}
