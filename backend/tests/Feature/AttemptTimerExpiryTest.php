<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * C-1 Timer normalization: attempts carry an authoritative `expires_at`
 * computed from a unit-aware exam duration. Guards against the historical
 * bug where total_time (minutes) was compared against elapsed seconds,
 * expiring a 120-minute exam after ~120 seconds.
 */
class AttemptTimerExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        // Fast path for slow local environments: BI_SKIP_MIGRATE=1 skips the
        // full re-migration and trusts an already-migrated BI_TEST_DB.
        // Fixtures are transaction-isolated and rolled back on teardown.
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
        Cache::flush();
    }

    /* ── helpers ─────────────────────────────────────────────── */

    private function category(bool $secondsUnit = false): ExamCategory
    {
        return ExamCategory::create([
            'name' => $secondsUnit ? 'Timer Test Quiz Cat' : 'Timer Test Cat',
            'slug' => $secondsUnit ? 'timer-test-quiz-cat' : 'timer-test-cat-' . uniqid(),
            'time_limit_unit_seconds' => $secondsUnit,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function exam(int $totalTime, bool $secondsUnit = false): Exam
    {
        $cat = $this->category($secondsUnit);

        return Exam::create([
            'exam_title' => 'Timer Test Exam ' . uniqid(),
            'category_id' => $cat->id,
            'total_time' => $totalTime,
            'passing_percentage' => 50,
            'is_active' => 1,
            'audience' => 'public',
            'created_by' => $this->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private ?User $testUser = null;

    private function user(): User
    {
        if ($this->testUser === null) {
            $roleId = (int) DB::table('roles')->where('slug', 'admin')->value('id');
            $this->testUser = User::factory()->create(['role_id' => $roleId]);
        }
        return $this->testUser;
    }

    /* ── tests ───────────────────────────────────────────────── */

    /** @test */
    public function exam_duration_is_unit_aware_minutes_by_default_seconds_when_flagged()
    {
        $minutesExam = $this->exam(120);
        $this->assertSame(7200, $minutesExam->getDurationSeconds(), '120-minute exam must be 7200 seconds');

        $secondsExam = $this->exam(600, true);
        $this->assertSame(600, $secondsExam->getDurationSeconds(), 'legacy quiz 600 (seconds) must stay 600 seconds');
    }

    /** @test */
    public function expires_at_is_computed_from_start_time_plus_duration()
    {
        $exam = $this->exam(120);
        $start = now()->subMinutes(5);

        $expiresAt = $exam->getExpiresAtFor($start);
        $this->assertEquals($start->copy()->addSeconds(7200)->toDateTimeString(), $expiresAt->toDateTimeString());

        $nowExpires = $exam->getExpiresAtFor();
        $this->assertGreaterThanOrEqual(7198, now()->diffInSeconds($nowExpires));
        $this->assertLessThanOrEqual(7200, now()->diffInSeconds($nowExpires));
    }

    /** @test */
    public function attempt_created_via_service_carries_authoritative_expires_at()
    {
        $exam = $this->exam(90);
        $student = User::factory()->create(['role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id')]);

        $result = app(\App\Services\ExamAttempt\ExamAttemptService::class)->startExam($student->id, $exam->id, 'test', 'web');
        $this->assertTrue($result['success'], 'attempt start should succeed: ' . ($result['message'] ?? ''));

        $attempt = $result['attempt']->fresh();
        $this->assertNotNull($attempt->expires_at, 'service must set expires_at at start');
        $this->assertGreaterThanOrEqual(5398, now()->diffInSeconds($attempt->expires_at), '90-minute exam → ~5400s window');
        $this->assertLessThanOrEqual(5400, now()->diffInSeconds($attempt->expires_at), '90-minute exam → ~5400s window');
        $this->assertFalse($attempt->hasTimeExpired());
        $this->assertEquals(5400, round($attempt->getRemainingTime(), -1));

        $attempt->update(['status' => 'abandoned']);
    }

    /** @test */
    public function has_time_expired_uses_expires_at_not_raw_total_time()
    {
        $exam = $this->exam(120);
        $student = User::factory()->create(['role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id')]);

        // The historical bug: 2 minutes elapsed on a 120-minute exam expired.
        $attempt = ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subSeconds(120),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => 10,
            'time_taken' => 0,
            'expires_at' => $exam->getExpiresAtFor(now()->subSeconds(120)),
        ]);

        $this->assertFalse($attempt->hasTimeExpired(), '2 minutes into a 120-minute exam must NOT be expired');

        // Past the deadline: expired.
        $attempt->update(['expires_at' => now()->subSeconds(5)]);
        $this->assertTrue($attempt->hasTimeExpired());

        $attempt->update(['status' => 'abandoned']);
    }

    /** @test */
    public function legacy_attempt_without_expires_at_derives_and_persists_it()
    {
        $exam = $this->exam(60);
        $student = User::factory()->create(['role_id' => (int) DB::table('roles')->where('slug', 'student')->value('id')]);

        $attempt = ExamAttempt::create([
            'user_id' => $student->id,
            'exam_id' => $exam->id,
            'start_time' => now()->subMinutes(10),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => 10,
            'time_taken' => 0,
        ]);

        $this->assertNull($attempt->expires_at, 'fixture must start without expires_at');
        $this->assertFalse($attempt->hasTimeExpired(), '10 minutes into a 60-minute exam must NOT be expired');

        $attempt->refresh();
        $this->assertNotNull($attempt->expires_at, 'first expiry check must derive and persist expires_at');
        $this->assertEquals(
            $attempt->start_time->copy()->addSeconds(3600)->toDateTimeString(),
            $attempt->expires_at->toDateTimeString()
        );

        $attempt->update(['status' => 'abandoned']);
    }

    /** @test */
    public function quiz_unit_flag_is_honored_for_seconds_based_categories()
    {
        // 600 with the seconds flag = 10 minutes, not 10 hours.
        $exam = $this->exam(600, true);
        $start = now()->subSeconds(660); // 11 minutes ago

        $attempt = ExamAttempt::create([
            'user_id' => $this->user()->id,
            'exam_id' => $exam->id,
            'start_time' => $start,
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => 10,
            'time_taken' => 0,
            'expires_at' => $exam->getExpiresAtFor($start),
        ]);

        $this->assertTrue($attempt->hasTimeExpired(), '600s quiz started 660s ago must be expired');
        $this->assertSame(0, $attempt->getRemainingTime());

        $attempt->update(['status' => 'abandoned']);
    }
}
