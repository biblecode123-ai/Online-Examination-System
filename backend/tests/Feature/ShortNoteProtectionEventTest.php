<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Client-side protection telemetry endpoint: auth required, event names
 * allowlisted, the note must exist as a short_note, and every accepted
 * report lands in the user_activity_logs audit trail.
 */
class ShortNoteProtectionEventTest extends TestCase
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

        $college = College::create(['name' => 'Telemetry College']);
        $dept = Department::create(['name' => 'Telemetry Department', 'college_id' => $college->id]);
        $course = Course::create(['code' => 'TEL', 'name' => 'Telemetry Course']);
        $course->departments()->attach($dept->id);

        $this->student = User::factory()->create([
            'role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id'),
        ]);

        $this->noteId = (int) StudyMaterial::create([
            'title' => 'Telemetry Note',
            'type' => 'short_note',
            'level' => 'course',
            'status' => 'published',
            'material_type' => 'txt',
            'content' => '<p>Body</p>',
            'course_id' => $course->id,
            'created_by' => $this->student->id,
            'is_active' => true,
            'audience' => 'public',
        ])->id;
    }

    public function test_requires_authentication(): void
    {
        $this->postJson("/api/v1/short-notes/{$this->noteId}/protection-events", ["event" => "copy_attempt"])
            ->assertStatus(401);
    }

    public function test_records_allowed_event_in_audit_log(): void
    {
        $this->actingAs($this->student, "sanctum")
            ->postJson("/api/v1/short-notes/{$this->noteId}/protection-events", ["event" => "screenshot_attempt"])
            ->assertStatus(200);

        $this->assertDatabaseHas('user_activity_logs', [
            "user_id" => $this->student->id,
            "activity_type" => "short_note_protection_event_screenshot_attempt",
            "reference_id" => $this->noteId,
        ]);
    }

    public function test_rejects_unknown_event_names(): void
    {
        $this->actingAs($this->student, "sanctum")
            ->postJson("/api/v1/short-notes/{$this->noteId}/protection-events", ["event" => "made_up_event"])
            ->assertStatus(422);

        $this->assertDatabaseMissing('user_activity_logs', [
            "user_id" => $this->student->id,
            "activity_type" => "short_note_protection_event_made_up_event",
        ]);
    }

    public function test_rejects_unknown_note_ids(): void
    {
        $this->actingAs($this->student, "sanctum")
            ->postJson("/api/v1/short-notes/99999999/protection-events", ["event" => "copy_attempt"])
            ->assertStatus(404);
    }
}
