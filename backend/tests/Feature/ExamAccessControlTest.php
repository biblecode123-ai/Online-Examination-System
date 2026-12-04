<?php

namespace Tests\Feature;

use App\Models\ExamAttempt;
use App\Models\ExamMode;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PremiumEligibilityService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ofijan exam access control (spec):
 *
 *   | user      | exam            | dept questions | premium | expected            |
 *   | guest     | any             | any            | no      | max 10 in TOTAL     |
 *   | logged in | free, own dept  | 100            | no      | all questions       |
 *   | logged in | premium, own    | 399 (<400)     | no      | full, no Premium    |
 *   | logged in | premium, own    | 400+           | no      | first 10 only       |
 *   | logged in | premium, own    | 400+           | yes     | all questions       |
 *   | logged in | other dept      | any            | either  | access denied       |
 *
 * Every number is computed at runtime: the department's available-question
 * count comes from the database and the threshold from
 * `services.premium.min_questions` (tests move that config to prove nothing
 * is hardcoded). Direct API calls and URL switches are exercised on purpose —
 * the rules must hold on the unversioned mirrors too.
 */
class ExamAccessControlTest extends TestCase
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

    private int $catId;
    private int $creatorId;
    private int $ownDeptId;
    private int $otherDeptId;

    protected function setUp(): void
    {
        parent::setUp();

        // API routes do not encrypt cookies (no EncryptCookies in the `api`
        // group), so the guest id travels in clear text in both directions.
        // `withCredentials()` makes getJson()/postJson() carry cookies at all
        // (Laravel drops them for JSON requests otherwise).
        $this->disableCookieEncryption()->withCredentials();

        // The student start route resolves `mode` against the exam_modes
        // catalog first — without those rows it 422s before any access rule.
        foreach (['test', 'study'] as $mode) {
            ExamMode::firstOrCreate(['name' => $mode], ['description' => ucfirst($mode) . ' mode']);
        }

        $this->catId = (int) DB::table('exam_categories')->insertGetId([
            'name' => 'Access Cat', 'slug' => 'access-cat-' . uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $collegeId = (int) DB::table('colleges')->insertGetId([
            'name' => 'Access College', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->ownDeptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Own Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherDeptId = (int) DB::table('departments')->insertGetId([
            'name' => 'Other Department', 'college_id' => $collegeId,
            'exam_category_id' => $this->catId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->creatorId = (int) DB::table('users')->insertGetId([
            'name' => 'Creator', 'email' => 'access-' . uniqid() . '@test.local',
            'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /* ── fixtures ────────────────────────────────────────────── */

    /** An exam with $questionCount approved questions (pivot-ordered). */
    private function makeExam(int $deptId, string $audience, bool $isPremium, int $questionCount = 15): int
    {
        $examId = (int) DB::table('exams')->insertGetId([
            'exam_title' => 'Access Exam ' . uniqid(),
            'category_id' => $this->catId,
            'department_id' => $deptId,
            'total_time' => 60, 'passing_percentage' => 50,
            'is_active' => 1,
            'is_premium' => $isPremium ? 1 : 0,
            'audience' => $audience,
            'created_by' => $this->creatorId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        for ($i = 1; $i <= $questionCount; $i++) {
            $questionId = (int) DB::table('questions')->insertGetId([
                'question_text' => "Question {$i} " . uniqid(),
                'question_type' => 'multiple_choice',
                'answer' => 'A', 'points' => 1,
                'approved' => 1,
                'created_by' => $this->creatorId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('exam_questions')->insert([
                'exam_id' => $examId, 'question_id' => $questionId,
                'order_number' => $i, 'points' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $examId;
    }

    /** The exam's canonical question ids (exam_questions order). */
    private function examQuestionIds(int $examId): array
    {
        return DB::table('exam_questions')
            ->where('exam_id', $examId)
            ->orderBy('order_number')
            ->pluck('question_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function student(int $deptId, array $overrides = []): User
    {
        return User::factory()->create($overrides + ['department_id' => $deptId]);
    }

    private function premiumStudent(int $deptId): User
    {
        $user = $this->student($deptId);
        $plan = Plan::create(['name' => 'Premium ' . uniqid(), 'price' => '200.00', 'duration_days' => 365, 'is_active' => true]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'start_date' => now()->subDays(10),
            'end_date' => now()->addMonths(11),
            'status' => 'active',
            'source' => 'admin',
        ]);

        return $user;
    }

    /** Question ids returned by a questions payload, in order. */
    private function questionIds($response): array
    {
        $json = $response->json();
        // Nested ({ data: { questions } }) and bare-array / flat shapes.
        $list = is_array($json)
            ? ($json['data']['questions'] ?? $json['questions'] ?? (array_is_list($json) ? $json : []))
            : [];

        return array_map(fn ($row) => (int) ($row['question']['id'] ?? $row['id']), $list);
    }

    /** `limit_info` wherever the endpoint puts it (nested or flat). */
    private function limitInfo($response): ?array
    {
        $json = $response->json();

        return $json['data']['limit_info'] ?? $json['limit_info'] ?? null;
    }

    /* ── 1. Guests: 10 questions in TOTAL, no bypass ─────────── */

    public function test_guest_gets_ten_questions_on_the_first_exam_then_login_is_required(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 15);

        $first = $this->withCookie('ofijan_guest_id', 'guest-a')
            ->getJson("/api/exams/public/{$exam}/questions");

        $first->assertOk();
        $info = $this->limitInfo($first);
        $this->assertTrue($info['has_limit']);
        $this->assertSame('guest', $info['lock']);
        $this->assertSame(15, $info['total_questions']);

        $this->assertCount(10, $this->questionIds($first), 'a guest may open exactly 10 questions');

        // Refreshing must not hand out a single new question.
        $refresh = $this->withCookie('ofijan_guest_id', 'guest-a')
            ->getJson("/api/exams/public/{$exam}/questions");

        $refresh->assertOk();
        $this->assertSame($this->questionIds($first), $this->questionIds($refresh), 'a refresh re-serves the same 10 questions only');

        // Budget spent → every question they have NOT unlocked yet (another
        // exam, another URL, a hand-made API call) needs Login/Register.
        $again = $this->withCookie('ofijan_guest_id', 'guest-a')
            ->getJson("/api/exams/public/{$exam}/questions");

        $again->assertOk();
        $this->assertCount(10, $this->questionIds($again), 'never more than the 10 already unlocked');

        $otherExam = $this->makeExam($this->ownDeptId, 'public', false, 12);
        $this->withCookie('ofijan_guest_id', 'guest-a')
            ->getJson("/api/exams/public/{$otherExam}/questions")
            ->assertStatus(403)
            ->assertJsonPath('code', 'GUEST_LIMIT_REACHED')
            ->assertJsonPath('error_code', 'GUEST_LIMIT_REACHED')
            ->assertJsonPath('requires_auth', true);
    }

    public function test_guest_cannot_reset_the_budget_by_switching_exam_or_endpoint(): void
    {
        $first = $this->makeExam($this->ownDeptId, 'public', false, 15);
        $second = $this->makeExam($this->ownDeptId, 'public', false, 8);

        $this->withCookie('ofijan_guest_id', 'guest-b')
            ->getJson("/api/exams/public/{$first}/questions")
            ->assertOk();

        // Every other question-delivering URL shares the SAME budget.
        foreach ([
            "/api/exams/{$second}/questions",           // unversioned mirror
            "/api/exams/public/{$second}/questions",    // public mirror
            "/api/exams/{$second}/full",                // full payload
            "/api/exams/question/by-exam/{$second}",    // answer-key mirror
            "/api/v1/exams/{$second}/questions",        // versioned (needs auth: 401)
        ] as $url) {
            $response = $this->withCookie('ofijan_guest_id', 'guest-b')->getJson($url);

            $this->assertContains(
                $response->status(),
                [401, 403],
                "guest reached {$url} with status {$response->status()}"
            );

            if ($response->status() === 403) {
                $this->assertSame('GUEST_LIMIT_REACHED', $response->json('code'), $url);
            }
        }

        // A freshly FABRICATED identity from the same device no longer mints
        // a new budget: it chains back to the budget this device already
        // spent (signed cookies + IP/User-Agent device continuity).
        $other = $this->withCookie('ofijan_guest_id', 'guest-c')
            ->getJson("/api/exams/public/{$second}/questions");

        $other->assertStatus(403)
            ->assertJsonPath('code', 'GUEST_LIMIT_REACHED')
            ->assertJsonPath('requires_auth', true);
    }

    public function test_cookie_rotating_client_cannot_exceed_the_guest_limit(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 15);
        $other = $this->makeExam($this->ownDeptId, 'public', false, 12);

        // Rotate through fabricated identities on every request: bare fake
        // ids, a tampered `uuid.signature` pair and a fresh unknown id.
        // None is server-issued, so none may reset the budget.
        $rotations = [
            'guest-rot-1',
            'guest-rot-2',
            'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee.forged-signature',
            'guest-rot-4',
            '11111111-2222-3333-4444-555555555555.bad-hmac',
        ];

        $served = [];
        foreach ($rotations as $fakeId) {
            $response = $this->withCookie('ofijan_guest_id', $fakeId)
                ->getJson("/api/exams/public/{$exam}/questions");

            $response->assertOk();
            $this->assertSame(
                'guest',
                $this->limitInfo($response)['lock'],
                'the rotated identity is still the same guest budget'
            );

            $served = array_merge($served, $this->questionIds($response));
        }

        $this->assertCount(
            10,
            array_unique($served),
            'a cookie-rotating client must never see more than 10 distinct questions in total'
        );

        // One more rotation onto a NEW exam: the spent budget must follow the
        // device, so question 11+ is refused with Login/Register required.
        $this->withCookie('ofijan_guest_id', 'guest-rot-6')
            ->getJson("/api/exams/public/{$other}/questions")
            ->assertStatus(403)
            ->assertJsonPath('code', 'GUEST_LIMIT_REACHED')
            ->assertJsonPath('error_code', 'GUEST_LIMIT_REACHED')
            ->assertJsonPath('requires_auth', true);
    }

    public function test_server_issued_signed_cookie_round_trips_to_the_same_budget(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 15);

        // No cookie on the first request → the server MINTS one and hands it
        // back HMAC-signed (`uuid.sig`, see ExamAccessService::signGuestId).
        $first = $this->getJson("/api/exams/public/{$exam}/questions");
        $first->assertOk();
        $this->assertCount(10, $this->questionIds($first));

        $signed = null;
        foreach ($first->baseResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'ofijan_guest_id') {
                $signed = $cookie->getValue();
            }
        }

        $this->assertNotNull($signed, 'the middleware must issue a guest cookie');
        $this->assertStringContainsString('.', $signed, 'the issued cookie must be HMAC-signed');

        $verified = \App\Services\Exam\ExamAccessService::verifyGuestCookie($signed);
        $this->assertNotNull($verified, 'a server-issued cookie must verify as trusted');
        $this->assertSame(
            $signed,
            \App\Services\Exam\ExamAccessService::signGuestId($verified),
            'verify(sign(id)) must round-trip to the exact cookie value'
        );

        // A tampered signature must NOT be trusted as that identity…
        $tampered = $signed . 'x';
        $this->assertNull(
            \App\Services\Exam\ExamAccessService::verifyGuestCookie($tampered),
            'a tampered signature must be rejected'
        );

        // …and replaying the REAL signed cookie continues the same budget:
        // same 10 questions re-served, never a fresh set.
        $second = $this->withCookie('ofijan_guest_id', $signed)
            ->getJson("/api/exams/public/{$exam}/questions");
        $second->assertOk();
        $this->assertSame($this->questionIds($first), $this->questionIds($second),
            'the signed cookie must map back to the same spent budget');

        // Tampered variant from the same device chains via fingerprint — still
        // never a fresh budget on another exam.
        $other = $this->makeExam($this->ownDeptId, 'public', false, 12);
        $this->withCookie('ofijan_guest_id', $tampered)
            ->getJson("/api/exams/public/{$other}/questions")
            ->assertStatus(403)
            ->assertJsonPath('code', 'GUEST_LIMIT_REACHED');
    }

    public function test_devices_behind_the_same_nat_keep_independent_budgets(): void
    {
        $first = $this->makeExam($this->ownDeptId, 'public', false, 15);
        $second = $this->makeExam($this->ownDeptId, 'public', false, 8);

        // Device A (same IP the NAT peers will share) spends its full budget.
        $this->withHeader('User-Agent', 'DeviceA/1.0')
            ->getJson("/api/exams/public/{$first}/questions")
            ->assertOk();

        $this->withHeader('User-Agent', 'DeviceA/1.0')
            ->getJson("/api/exams/public/{$second}/questions")
            ->assertStatus(403)
            ->assertJsonPath('code', 'GUEST_LIMIT_REACHED');

        // Device B — same NAT IP, different device — must NOT inherit A's
        // spent budget: it gets its own fresh 10-question budget.
        $b = $this->withHeader('User-Agent', 'DeviceB/1.0')
            ->getJson("/api/exams/public/{$second}/questions");

        $b->assertOk();
        $this->assertCount(8, $this->questionIds($b), 'a campus-NAT peer keeps its own independent budget');
    }

    public function test_guest_budget_counts_distinct_questions_across_exams(): void
    {
        $small = $this->makeExam($this->ownDeptId, 'public', false, 6);
        $large = $this->makeExam($this->ownDeptId, 'public', false, 20);

        $one = $this->withCookie('ofijan_guest_id', 'guest-d')
            ->getJson("/api/exams/public/{$small}/questions");
        $one->assertOk();
        $this->assertCount(6, $this->questionIds($one));

        // 6 of 10 spent → only 4 more, taken from the next exam.
        $two = $this->withCookie('ofijan_guest_id', 'guest-d')
            ->getJson("/api/exams/public/{$large}/questions");
        $two->assertOk();
        $this->assertCount(4, $this->questionIds($two), 'the guest has 4 questions of budget left');
    }

    /* ── 2. Department wall ──────────────────────────────────── */

    public function test_student_of_another_department_cannot_open_questions_on_any_endpoint(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 12);
        $foreign = $this->student($this->otherDeptId);

        foreach ([
            "/api/v1/exams/{$exam}/questions",
            "/api/v1/exams/public/{$exam}/questions",
            "/api/exams/{$exam}/questions",
            "/api/exams/public/{$exam}/questions",
            "/api/exams/{$exam}/full",
            "/api/exams/question/by-exam/{$exam}",
        ] as $url) {
            $response = $this->actingAs($foreign, 'sanctum')->getJson($url);

            $response->assertStatus(403);
            $this->assertSame('DEPARTMENT_MISMATCH', $response->json('error_code'), $url);
            $this->assertStringNotContainsString('question_text', $response->getContent(), $url);
        }

        // The exam stays VISIBLE (metadata) — only opening its questions is
        // denied, which is exactly "can see, cannot open".
        $this->actingAs($foreign, 'sanctum')->getJson("/api/v1/exams/public/{$exam}")
            ->assertOk()
            ->assertJsonPath('id', $exam);

        $this->actingAs($foreign, 'sanctum')->getJson('/api/v1/exams/public?page=1')
            ->assertOk();
    }

    public function test_student_without_a_department_must_select_one_first(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 5);
        $noDept = $this->student($this->ownDeptId, ['department_id' => null]);

        $this->actingAs($noDept, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions")
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'DEPARTMENT_REQUIRED');
    }

    /* ── 3. Free exams are fully accessible ──────────────────── */

    public function test_free_exam_of_the_own_department_is_fully_accessible(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 15);
        $student = $this->student($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions");

        $response->assertOk();
        $info = $this->limitInfo($response);
        $this->assertFalse($info['has_limit'], 'free exams never carry a limit');
        $this->assertFalse($info['requires_upgrade']);
        $this->assertSame(15, $info['total_questions']);

        $this->assertCount(15, $this->questionIds($response), 'no 10-question limit for signed-in students on free exams');
    }

    public function test_free_exam_is_fully_accessible_through_the_unversioned_mirror_too(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'public', false, 15);
        $student = $this->student($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/exams/{$exam}/questions");

        $response->assertOk();
        $this->assertFalse($this->limitInfo($response)['has_limit']);
        $this->assertCount(15, $this->questionIds($response));
    }

    /* ── 4. Premium exams below the threshold ────────────────── */

    public function test_premium_exam_in_a_department_below_the_threshold_needs_no_premium(): void
    {
        // Default threshold (400) — the department only has 15 questions.
        $this->assertSame(400, PremiumEligibilityService::minQuestions());

        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->student($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions");

        $response->assertOk();
        $info = $this->limitInfo($response);
        $this->assertFalse($info['has_limit']);
        $this->assertFalse($info['requires_upgrade']);

        $this->assertCount(15, $this->questionIds($response), 'a department below the threshold has no Premium wall');
        $this->assertStringNotContainsString('Premium subscription required', $response->getContent());
    }

    /* ── 5./6. Premium exams at or above the threshold ──────── */

    public function test_non_premium_student_gets_only_the_first_ten_questions_when_department_is_eligible(): void
    {
        config(['services.premium.min_questions' => 5]); // department has 15+ available questions

        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $this->assertTrue(PremiumEligibilityService::isEligible($this->ownDeptId));

        $student = $this->student($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions");

        $response->assertOk();
        $info = $this->limitInfo($response);
        $this->assertTrue($info['has_limit']);
        $this->assertSame('premium', $info['lock']);
        $this->assertTrue($info['requires_upgrade']);
        $this->assertSame(10, $info['question_limit']);
        $this->assertSame(15, $info['total_questions']);

        $ids = $this->questionIds($response);
        $this->assertCount(10, $ids, 'exactly the first 10 questions are served');

        // …which means questions 11+ are absent from the payload entirely —
        // they can neither be read nor leak answer / explanation / is_correct.
        $served = $this->examQuestionIds($exam);
        $this->assertSame(array_slice($served, 0, 10), $ids);
        $this->assertSame(5, count(array_slice($served, 10)), '5 questions stay locked');

        $content = $response->getContent();
        $this->assertStringNotContainsString('"explanation":"', $content);
        $this->assertStringNotContainsString('"is_correct":true', $content);
        $this->assertStringNotContainsString('"answer":"A"', $content);
    }

    public function test_premium_student_gets_every_question_of_a_premium_exam(): void
    {
        config(['services.premium.min_questions' => 5]);

        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->premiumStudent($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions");

        $response->assertOk();
        $info = $this->limitInfo($response);
        $this->assertFalse($info['has_limit']);
        $this->assertFalse($info['requires_upgrade']);

        $this->assertCount(15, $this->questionIds($response));
    }

    public function test_locked_questions_never_appear_on_the_answer_key_mirror(): void
    {
        config(['services.premium.min_questions' => 5]);

        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->student($this->ownDeptId);

        $response = $this->actingAs($student, 'sanctum')->getJson("/api/exams/question/by-exam/{$exam}");

        $response->assertOk();
        $ids = $this->questionIds($response);
        $this->assertCount(10, $ids, 'the answer-key mirror is capped as well');

        $canonical = $this->examQuestionIds($exam);
        $this->assertSame(array_slice($canonical, 0, 10), $ids);

        // The 5 locked questions are not serialized AT ALL, so their answers
        // and explanations cannot be read from this endpoint either.
        $content = $response->getContent();
        foreach (array_slice($canonical, 10) as $lockedId) {
            $this->assertSame(
                0,
                preg_match('/"id":\s*' . $lockedId . '\b/', $content),
                "locked question {$lockedId} leaked through the answer-key mirror"
            );
        }
    }

    public function test_attempt_start_is_capped_to_the_questions_the_student_can_see(): void
    {
        config(['services.premium.min_questions' => 5]);

        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->student($this->ownDeptId);

        $start = $this->actingAs($student, 'sanctum')->postJson("/api/v1/student/exams/{$exam}/start", [
            'exam_id' => $exam, 'mode' => 'test',
        ]);

        $start->assertOk();
        $attemptId = (int) $start->json('attempt.id');
        $attempt = ExamAttempt::find($attemptId);

        $this->assertSame(10, (int) $attempt->total_questions, 'the attempt covers only the visible questions');
        $this->assertCount(10, $attempt->access_question_ids ?? []);

        // Answering question #11 (locked) via a direct API call must fail.
        $lockedId = (int) DB::table('exam_questions')
            ->where('exam_id', $exam)->orderBy('order_number', 'desc')
            ->value('question_id');

        $this->actingAs($student, 'sanctum')->postJson('/api/v1/student/exams/attempts/' . $attemptId . '/answer', [
            'attempt_id' => $attemptId,
            'question_id' => $lockedId,
            'selected_option' => 'A',
        ])->assertStatus(403);
    }

    public function test_premium_exam_attempt_of_a_free_student_covers_the_whole_exam_below_the_threshold(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->student($this->ownDeptId);

        $start = $this->actingAs($student, 'sanctum')->postJson("/api/v1/student/exams/{$exam}/start", [
            'exam_id' => $exam, 'mode' => 'test',
        ]);

        $start->assertOk();
        $attempt = ExamAttempt::find((int) $start->json('attempt.id'));
        $this->assertSame(15, (int) $attempt->total_questions);
        $this->assertEmpty($attempt->access_question_ids, 'an uncapped attempt stores no subset');
    }

    /* ── 7. The 400 threshold is dynamic ─────────────────────── */

    public function test_threshold_is_read_from_config_and_flips_the_result(): void
    {
        $exam = $this->makeExam($this->ownDeptId, 'premium', true, 15);
        $student = $this->student($this->ownDeptId);

        // Threshold above the department's available count → full access.
        config(['services.premium.min_questions' => 400]);
        $this->assertSame(400, PremiumEligibilityService::minQuestions());
        $this->assertFalse(PremiumEligibilityService::isEligible($this->ownDeptId));
        $this->assertCount(15, $this->questionIds(
            $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions")
        ));

        // Same department, same exam, lower threshold → capped at 10.
        config(['services.premium.min_questions' => 7]);
        $this->assertSame(7, PremiumEligibilityService::minQuestions());
        $this->assertTrue(PremiumEligibilityService::isEligible($this->ownDeptId));
        $this->assertCount(10, $this->questionIds(
            $this->actingAs($student, 'sanctum')->getJson("/api/v1/exams/{$exam}/questions")
        ));
    }

    public function test_available_question_count_is_computed_from_the_database(): void
    {
        // 12 questions are attached to an exam of the own department in setUp
        // fixtures — the count must follow the data, not a constant.
        $this->makeExam($this->ownDeptId, 'public', false, 12);

        $count = PremiumEligibilityService::availableQuestionCount($this->ownDeptId);

        $this->assertSame(
            12,
            $count,
            'only the questions linked to this department are counted'
        );
        $this->assertNotSame(400, $count);
    }
}
