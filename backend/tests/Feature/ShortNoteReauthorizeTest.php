<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Course;
use App\Models\Department;
use App\Models\StudyMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Progressive-escalation re-authentication: a locked note viewer can be
 * unlocked only by confirming the student's own account password.
 * Hash-verified, rate-limited by throttle:short-notes, fully audited.
 */
class ShortNoteReauthorizeTest extends TestCase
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

        $college = College::create(['name' => 'Reauth College']);
        $dept = Department::create(['name' => 'Reauth Department', 'college_id' => $college->id]);
        $course = Course::create(['code' => 'REA', 'name' => 'Reauth Course']);
        $course->departments()->attach($dept->id);

        $this->student = User::factory()->create([
            'role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id'),
            'password' => Hash::make('correct-horse-battery'),
        ]);

        $this->noteId = (int) StudyMaterial::create([
            'title' => 'Reauth Note',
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
        $this->postJson("/api/v1/short-notes/{$this->noteId}/reauthorize", ['password' => 'x'])
            ->assertStatus(401);
    }

    public function test_correct_password_unlocks_and_is_audited(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/short-notes/{$this->noteId}/reauthorize", ['password' => 'correct-horse-battery'])
            ->assertStatus(200);

        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $this->student->id,
            'activity_type' => 'short_note_reauthorized',
            'reference_id' => $this->noteId,
        ]);
    }

    public function test_wrong_password_rejects_and_is_audited(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/short-notes/{$this->noteId}/reauthorize", ['password' => 'wrong-password'])
            ->assertStatus(422);

        $this->assertDatabaseHas('user_activity_logs', [
            'user_id' => $this->student->id,
            'activity_type' => 'short_note_reauth_failed',
            'reference_id' => $this->noteId,
        ]);
    }

    public function test_password_is_never_logged_or_returned(): void
    {
        $this->actingAs($this->student, 'sanctum')
            ->postJson("/api/v1/short-notes/{$this->noteId}/reauthorize", ['password' => 'correct-horse-battery'])
            ->assertStatus(200)
            ->assertJsonMissingExact(['correct-horse-battery']);

        $this->assertDatabaseMissing('user_activity_logs', [
            'description' => 'correct-horse-battery',
        ]);
    }
}
