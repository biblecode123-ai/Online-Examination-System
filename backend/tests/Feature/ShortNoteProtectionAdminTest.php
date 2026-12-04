<?php

namespace Tests\Feature;

use App\Models\StudyMaterial;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\ShortNoteProtectionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Admin panel for short-note protection: settings tuning (validation,
 * authorization, audit) and the per-student violation history aggregate.
 */
class ShortNoteProtectionAdminTest extends TestCase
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
        try {
            $this->beforeRefreshingDatabase();
            $this->usingInMemoryDatabase()
                ? $this->refreshInMemoryDatabase()
                : $this->refreshTestDatabase();
            $this->afterRefreshingDatabase();
        } catch (QueryException) {
            $this->markTestSkipped('Migrations not compatible with ' . DB::getDriverName() . ' — requires MySQL');
        } catch (\BadMethodCallException) {
            $this->markTestSkipped('SQLite cannot drop foreign keys during migrations — requires MySQL');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);
    }

    /* ── helpers ─────────────────────────────────────────────── */

    private function adminUser(): User
    {
        $roleId = (int) DB::table('roles')->where('slug', 'admin')->value('id');
        return User::factory()->create(['role_id' => $roleId]);
    }

    private function studentUser(): User
    {
        $roleId = (int) DB::table('roles')->where('slug', 'student')->value('id');
        return User::factory()->create(['role_id' => $roleId]);
    }

    private function note(int $creatorId): StudyMaterial
    {
        return StudyMaterial::create([
            'title' => 'Secured Note ' . uniqid(),
            'type' => 'short_note',
            'material_type' => 'txt',
            'file_path' => 'notes/x.txt',
            'content' => 'protected body',
            'status' => 'published',
            'audience' => 'public',
            'department_id' => 1,
            'created_by' => $creatorId,
        ]);
    }

    private function logEvent(int $userId, string $type, ?int $noteId = null): void
    {
        UserActivityLog::create([
            'user_id' => $userId,
            'activity_type' => $type,
            'reference_id' => $noteId,
            'description' => 'test event',
            'ip_address' => '127.0.0.1',
        ]);
    }

    /* ── authorization ───────────────────────────────────────── */

    /** @test */
    public function guests_and_students_are_rejected_on_all_admin_endpoints()
    {
        $admin = $this->adminUser();
        $student = $this->studentUser();

        $this->getJson('/api/v1/admin/short-note-protection/settings')->assertStatus(401);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/settings')->assertStatus(403);

        $this->actingAs($student, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', ['settings' => []])->assertStatus(403);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/events')->assertStatus(403);

        $this->actingAs($student, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/students')->assertStatus(403);

        // Admin passes on all four.
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/settings')->assertStatus(200);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/events')->assertStatus(200);
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/students')->assertStatus(200);
    }

    /* ── settings ────────────────────────────────────────────── */

    /** @test */
    public function settings_endpoint_returns_settings_and_event_catalogue()
    {
        $admin = $this->adminUser();

        $res = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/settings')
            ->assertStatus(200)
            ->json('data');

        $this->assertArrayHasKey('settings', $res);
        $this->assertArrayHasKey('event_types', $res);
        $this->assertEquals(3, $res['settings']['short_note_escalation_warn_at']);
        $this->assertEquals(5, $res['settings']['short_note_escalation_lock_at']);
        $this->assertContains('copy_attempt', $res['event_types']);
        $this->assertContains('escalation_locked', $res['event_types']);
    }

    /** @test */
    public function admin_can_tune_escalation_thresholds_and_they_reach_the_student_flags()
    {
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', [
                'settings' => [
                    'short_note_escalation_warn_at' => 2,
                    'short_note_escalation_lock_at' => 4,
                    'short_note_watermark_text' => 'OFIJAN — DO NOT COPY',
                ],
            ])
            ->assertStatus(200);

        $this->assertEquals(2, SystemSetting::where('setting_key', 'short_note_escalation_warn_at')->value('setting_value'));
        $this->assertEquals(4, SystemSetting::where('setting_key', 'short_note_escalation_lock_at')->value('setting_value'));

        // The student-facing flags channel must reflect the tuned values.
        $flags = ShortNoteProtectionService::flags();
        $this->assertSame(2, $flags['escalation_warn_at']);
        $this->assertSame(4, $flags['escalation_lock_at']);

        // Change is audited.
        $this->assertDatabaseHas('user_activity_logs', [
            'activity_type' => 'short_note_protection_settings_updated',
            'user_id' => $admin->id,
        ]);
    }

    /** @test */
    public function validation_rejects_out_of_bounds_and_inconsistent_thresholds_and_unknown_keys()
    {
        $admin = $this->adminUser();

        // lock < warn is inconsistent.
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', [
                'settings' => [
                    'short_note_escalation_warn_at' => 4,
                    'short_note_escalation_lock_at' => 2,
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.short_note_escalation_lock_at', function ($v) {
                return is_string($v) && str_contains($v, 'Lock threshold');
            });

        // Out of bounds.
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', [
                'settings' => ['short_note_escalation_warn_at' => 5000],
            ])->assertStatus(422);

        // Unknown key never reaches storage.
        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', [
                'settings' => ['totally_not_a_setting' => 'x'],
            ])->assertStatus(422);

        // Nothing was written by any of the failed calls.
        $this->assertDatabaseMissing('system_settings', ['setting_key' => 'totally_not_a_setting']);
    }

    /** @test */
    public function bool_settings_are_persisted_as_storable_strings()
    {
        $admin = $this->adminUser();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/short-note-protection/settings', [
                'settings' => [
                    'short_note_watermark_enabled' => false,
                    'short_note_copy_protection_enabled' => false,
                ],
            ])->assertStatus(200);

        $this->assertEquals('0', SystemSetting::where('setting_key', 'short_note_watermark_enabled')->value('setting_value'));

        // And the service casts them back to real booleans.
        $this->assertFalse(ShortNoteProtectionService::settings()['short_note_watermark_enabled']);
        $this->assertFalse(ShortNoteProtectionService::settings()['short_note_copy_protection_enabled']);
    }

    /* ── violation history ───────────────────────────────────── */

    /** @test */
    public function students_endpoint_aggregates_violations_per_student_ordered_by_risk()
    {
        $admin = $this->adminUser();
        $creator = $this->adminUser();
        $studentA = $this->studentUser();
        $studentB = $this->studentUser();
        $note = $this->note($creator->id);

        // A: 2 violations + 1 lock + 1 failed reauth.
        $this->logEvent($studentA->id, 'short_note_protection_event_copy_attempt', $note->id);
        $this->logEvent($studentA->id, 'short_note_protection_event_focus_loss', $note->id);
        $this->logEvent($studentA->id, 'short_note_protection_event_escalation_locked', $note->id);
        $this->logEvent($studentA->id, 'short_note_reauth_failed', $note->id);
        // B: 1 violation.
        $this->logEvent($studentB->id, 'short_note_protection_event_print_attempt', $note->id);

        // Noise that must be ignored: plain views are not violations.
        $this->logEvent($studentA->id, 'short_note_view', $note->id);

        $rows = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/students')
            ->assertStatus(200)
            ->json('data.data');

        $byUser = collect($rows)->keyBy('user_id');

        $this->assertEquals(4, $byUser[$studentA->id]['violations']);
        $this->assertEquals(1, $byUser[$studentA->id]['distinct_notes']);
        $this->assertEquals(1, $byUser[$studentA->id]['locks']);
        $this->assertEquals(1, $byUser[$studentA->id]['failed_reauths']);

        $this->assertEquals(1, $byUser[$studentB->id]['violations']);

        // Risk ordering: A before B.
        $ids = collect($rows)->pluck('user_id')->values();
        $this->assertLessThan($ids->search($studentB->id), $ids->search($studentA->id));
    }

    /** @test */
    public function students_search_filters_by_name_and_email()
    {
        $admin = $this->adminUser();
        $target = $this->studentUser();
        $other = $this->studentUser();

        $target->update(['name' => 'Zikriel Testerson', 'email' => 'zikriel.test@example.com']);
        $other->update(['name' => 'Random Person', 'email' => 'random@example.com']);

        $this->logEvent($target->id, 'short_note_protection_event_copy_attempt');
        $this->logEvent($other->id, 'short_note_protection_event_copy_attempt');

        $rows = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/students?search=Zikriel')
            ->assertStatus(200)
            ->json('data.data');

        $this->assertCount(1, $rows);
        $this->assertEquals($target->id, $rows[0]['user_id']);
    }

    /** @test */
    public function events_endpoint_returns_rows_with_user_and_note_and_applies_filters()
    {
        $admin = $this->adminUser();
        $creator = $this->adminUser();
        $student = $this->studentUser();
        $noteA = $this->note($creator->id);
        $noteB = $this->note($creator->id);

        $this->logEvent($student->id, 'short_note_protection_event_copy_attempt', $noteA->id);
        $this->logEvent($student->id, 'short_note_protection_event_focus_loss', $noteB->id);
        $this->logEvent($student->id, 'short_note_view', $noteA->id);

        $res = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/events')
            ->assertStatus(200)
            ->json('data');

        $this->assertGreaterThanOrEqual(3, $res['total']);

        $first = collect($res['data'])->firstWhere('note_id', $noteA->id);
        $this->assertNotNull($first);
        $this->assertEquals($student->id, $first['user']['id']);
        $this->assertEquals($noteA->title, $first['note_title']);

        // activity_type filter.
        $only = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/admin/short-note-protection/events?activity_type=short_note_protection_event_escalation_locked')
            ->assertStatus(200)
            ->json('data.data');
        foreach ($only as $row) {
            $this->assertEquals('short_note_protection_event_escalation_locked', $row['event_type']);
        }

        // note_id filter.
        $noteRows = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/admin/short-note-protection/events?note_id={$noteB->id}")
            ->assertStatus(200)
            ->json('data.data');
        foreach ($noteRows as $row) {
            $this->assertEquals($noteB->id, $row['note_id']);
        }
    }
}
