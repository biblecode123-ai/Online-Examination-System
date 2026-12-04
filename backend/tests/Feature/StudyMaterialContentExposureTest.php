<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Generic /study-materials endpoints must never hand note content to
 * students: the protected viewer (/short-notes/{id}) is the only content
 * path. Locks in the staff-gating of content fields and the short-note
 * download protection settings.
 */
class StudyMaterialContentExposureTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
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

    private User $student;
    private User $admin;
    private Course $course;
    private int $noteId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        if (!DB::table('exam_categories')->where('slug', 'exit-exam')->exists()) {
            DB::table('exam_categories')->insert([
                'name' => 'Exit Exam', 'slug' => 'exit-exam',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $college = College::create(['name' => 'Exposure College']);
        $dept = Department::create(['name' => 'Exposure Department', 'college_id' => $college->id]);
        $this->course = Course::create(['code' => 'EXP', 'name' => 'Exposure Course']);
        $this->course->departments()->attach($dept->id);

        $this->student = User::factory()->create([
            'role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id'),
        ]);
        $this->admin = User::factory()->create([
            'role_id' => (int) DB::table('roles')->where('slug', 'admin')->value('id'),
        ]);

        $this->noteId = (int) StudyMaterial::create([
            'title' => 'Secret Body Note',
            'type' => 'short_note',
            'level' => 'course',
            'status' => 'published',
            'material_type' => 'txt',
            'content' => '<p>THE-FULL-SECRET-BODY<script>alert(1)</script></p>',
            'course_id' => $this->course->id,
            'created_by' => $this->admin->id,
            'is_active' => true,
            'audience' => 'public',
        ])->id;
    }

    public function test_guest_detail_response_contains_no_note_content(): void
    {
        $this->getJson('/api/v1/study-materials/' . $this->noteId)
            ->assertStatus(200)
            ->assertJsonMissingExact(['THE-FULL-SECRET-BODY'])
            ->assertJsonMissingExact(['<p>THE-FULL-SECRET-BODY']);
    }

    public function test_student_detail_response_contains_no_note_content(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/study-materials/' . $this->noteId)
            ->assertStatus(200)
            ->assertJsonMissingExact(['THE-FULL-SECRET-BODY']);
    }

    public function test_staff_detail_response_includes_note_content(): void
    {
        $body = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/study-materials/' . $this->noteId)
            ->assertStatus(200)
            ->json();

        $this->assertStringContainsString('THE-FULL-SECRET-BODY', (string) ($body['data']['content'] ?? ''));
    }

    public function test_material_list_contains_no_note_content(): void
    {
        $this->getJson('/api/v1/study-materials?type=short_note')
            ->assertStatus(200)
            ->assertJsonMissingExact(['THE-FULL-SECRET-BODY']);
    }

    public function test_student_download_of_short_note_is_blocked_by_default(): void
    {
        Storage::fake('public');
        $path = 'materials/secret-note-' . uniqid() . '.txt';
        Storage::disk('public')->put($path, 'FILE-BODY-CONTENT');

        $material = StudyMaterial::create([
            'title' => 'Downloadable Note', 'type' => 'short_note', 'level' => 'course',
            'status' => 'published', 'material_type' => 'txt',
            'content' => '<p>Note body</p>',
            'file_path' => $path, 'file_extension' => 'txt', 'original_filename' => 'secret-note.txt',
            'course_id' => $this->course->id,
            'created_by' => $this->admin->id,
            'is_active' => true, 'audience' => 'public',
        ]);

        // Default protection settings disable short-note downloads for students.
        $this->actingAs($this->student, 'sanctum')
            ->get('/api/v1/study-materials/' . $material->id . '/download')
            ->assertStatus(403);

        // The denial is auditable.
        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $this->student->id,
            'activity_type' => 'short_note_download_denied',
            'reference_id' => $material->id,
        ]);
    }

    public function test_staff_download_of_short_note_is_allowed(): void
    {
        Storage::fake('public');
        $path = 'materials/staff-note-' . uniqid() . '.txt';
        Storage::disk('public')->put($path, 'FILE-BODY-CONTENT');

        $material = StudyMaterial::create([
            'title' => 'Staff Note', 'type' => 'short_note', 'level' => 'course',
            'status' => 'published', 'material_type' => 'txt',
            'file_path' => $path, 'file_extension' => 'txt', 'original_filename' => 'staff-note.txt',
            'course_id' => $this->course->id,
            'created_by' => $this->admin->id,
            'is_active' => true, 'audience' => 'public',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->get('/api/v1/study-materials/' . $material->id . '/download')
            ->assertStatus(200);
    }
}
