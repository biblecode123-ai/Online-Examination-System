<?php

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Plan;
use App\Models\StudyMaterial;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AudienceAccessTest extends TestCase
{
    use RefreshDatabase;

    private Plan $freePlan;
    private Plan $premiumPlan;
    private Plan $tutorialPlan;
    private ?\App\Models\Department $ownDepartment = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Every user in these audience-rule tests must have a department so the
        // exam-access gate decides on the correct department rule (not a
        // null-dept DEPARTMENT_MISMATCH/INSUFFICIENT_ENTITLEMENT).
        $this->ownDepartment = \App\Models\Department::factory()->create(['name' => 'Audience Access Dep']);

        $this->freePlan = Plan::create([
            'name' => 'Free', 'price' => '0.00', 'duration_days' => 365, 'is_active' => true,
        ]);
        $this->premiumPlan = Plan::create([
            'name' => 'Premium', 'price' => '200.00', 'duration_days' => 365, 'is_active' => true,
        ]);
        $this->tutorialPlan = Plan::create([
            'name' => 'Tutorial', 'price' => '400.00', 'duration_days' => 365, 'is_active' => true,
        ]);
    }

    private function makeUser(string $plan = 'free', bool $expired = false): User
    {
        $user = User::factory()->create(['department_id' => $this->ownDepartment->id]);

        if ($plan !== 'free') {
            $planModel = $this->{$plan.'Plan'};
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $planModel->id,
                'start_date' => now()->subDays(10),
                'end_date' => $expired ? now()->subDay() : now()->addMonths(11),
                'status' => 'active',
                'source' => 'admin',
            ]);
        }

        return $user;
    }

    private function makeExam(string $audience = 'public'): Exam
    {
        $category = ExamCategory::create(['name' => 'Test Category', 'slug' => 'test-category-'.uniqid()]);
        $creator = User::factory()->create(['department_id' => $this->ownDepartment->id]);

        return Exam::create([
            'exam_title' => 'Audience Test Exam '.$audience,
            'category_id' => $category->id,
            'exam_type' => 'normal',
            'total_time' => 60,
            'created_by' => $creator->id,
            'is_active' => true,
            'audience' => $audience,
        ]);
    }

    private function makeMaterial(string $audience = 'public'): StudyMaterial
    {
        $creator = User::factory()->create(['department_id' => $this->ownDepartment->id]);

        return StudyMaterial::create([
            'title' => 'Audience Test Note '.$audience,
            'type' => 'short_note',
            'file_path' => 'notes/test.pdf',
            'created_by' => $creator->id,
            'is_active' => true,
            'audience' => $audience,
        ]);
    }

    private function asUser(?User $user): static
    {
        if ($user) {
            Sanctum::actingAs($user, ['*']);
        }

        return $this;
    }

    // ---------------------------------------------------------------
    // EXAMS — show endpoint (guarded by 'audience' middleware)
    // ---------------------------------------------------------------

    public function test_public_exam_accessible_to_everyone(): void
    {
        $exam = $this->makeExam('public');

        $this->asUser(null)->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
        $this->asUser($this->makeUser('free'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
        $this->asUser($this->makeUser('premium'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
    }

    public function test_premium_exam_requires_premium_or_tutorial(): void
    {
        $exam = $this->makeExam('premium');

        $this->asUser(null)->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser($this->makeUser('free'))->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser($this->makeUser('premium'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
    }

    public function test_tutorial_exam_requires_tutorial_only(): void
    {
        $exam = $this->makeExam('tutorial');

        $this->asUser(null)->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser($this->makeUser('free'))->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser($this->makeUser('premium'))->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
    }

    public function test_specific_exam_only_for_assigned_student(): void
    {
        $exam = $this->makeExam('specific');
        $assigned = $this->makeUser('tutorial');
        $other = $this->makeUser('tutorial');
        $exam->syncAudienceUsers([$assigned->id]);

        $this->asUser($assigned)->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
        $this->asUser($other)->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
        $this->asUser(null)->getJson("/api/v1/exams/public/{$exam->id}")->assertForbidden();
    }

    public function test_expired_premium_and_tutorial_lose_access(): void
    {
        $premiumExam = $this->makeExam('premium');
        $tutorialExam = $this->makeExam('tutorial');

        $expiredPremium = $this->makeUser('premium', true);
        $expiredTutorial = $this->makeUser('tutorial', true);

        $this->asUser($expiredPremium)->getJson("/api/v1/exams/public/{$premiumExam->id}")->assertForbidden();
        $this->asUser($expiredTutorial)->getJson("/api/v1/exams/public/{$tutorialExam->id}")->assertForbidden();
        $this->asUser($expiredTutorial)->getJson("/api/v1/exams/public/{$premiumExam->id}")->assertForbidden();
    }

    // ---------------------------------------------------------------
    // STUDY MATERIALS — show endpoint (guarded by 'audience' middleware)
    // ---------------------------------------------------------------

    public function test_public_material_accessible_to_everyone(): void
    {
        $material = $this->makeMaterial('public');

        $this->asUser(null)->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
        $this->asUser($this->makeUser('free'))->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
    }

    public function test_premium_material_requires_premium_or_tutorial(): void
    {
        $material = $this->makeMaterial('premium');

        $this->asUser($this->makeUser('free'))->getJson("/api/v1/study-materials/{$material->id}")->assertForbidden();
        $this->asUser($this->makeUser('premium'))->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
    }

    public function test_tutorial_material_requires_tutorial_only(): void
    {
        $material = $this->makeMaterial('tutorial');

        $this->asUser($this->makeUser('free'))->getJson("/api/v1/study-materials/{$material->id}")->assertForbidden();
        $this->asUser($this->makeUser('premium'))->getJson("/api/v1/study-materials/{$material->id}")->assertForbidden();
        $this->asUser($this->makeUser('tutorial'))->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
    }

    public function test_specific_material_only_for_assigned_student(): void
    {
        $material = $this->makeMaterial('specific');
        $assigned = $this->makeUser('tutorial');
        $other = $this->makeUser('tutorial');
        $material->syncAudienceUsers([$assigned->id]);

        $this->asUser($assigned)->getJson("/api/v1/study-materials/{$material->id}")->assertOk();
        $this->asUser($other)->getJson("/api/v1/study-materials/{$material->id}")->assertForbidden();
    }

    // ---------------------------------------------------------------
    // LISTINGS — audience filtering
    // ---------------------------------------------------------------

    public function test_exam_listing_filters_by_audience(): void
    {
        $this->makeExam('public');
        $this->makeExam('premium');
        $this->makeExam('tutorial');
        $specific = $this->makeExam('specific');
        $assigned = $this->makeUser('tutorial');
        $specific->syncAudienceUsers([$assigned->id]);

        $free = $this->makeUser('free');
        $premium = $this->makeUser('premium');
        $tutorial = $this->makeUser('tutorial');

        $this->asUser($free)->getJson('/api/v1/exams/public')
            ->assertOk()
            ->assertJsonFragment(['audience' => 'public'])
            ->assertJsonMissing(['audience' => 'premium'])
            ->assertJsonMissing(['audience' => 'tutorial']);

        $this->asUser($premium)->getJson('/api/v1/exams/public')
            ->assertOk()
            ->assertJsonFragment(['audience' => 'premium'])
            ->assertJsonMissing(['audience' => 'tutorial']);

        $this->asUser($tutorial)->getJson('/api/v1/exams/public')
            ->assertOk()
            ->assertJsonFragment(['audience' => 'tutorial']);

        $this->asUser($assigned)->getJson('/api/v1/exams/public')
            ->assertOk()->assertJsonFragment(['audience' => 'specific']);
    }

    public function test_material_listing_filters_by_audience(): void
    {
        $this->makeMaterial('public');
        $this->makeMaterial('premium');
        $this->makeMaterial('tutorial');
        $specific = $this->makeMaterial('specific');
        $assigned = $this->makeUser('tutorial');
        $specific->syncAudienceUsers([$assigned->id]);

        $free = $this->makeUser('free');
        $tutorial = $this->makeUser('tutorial');

        $this->asUser($free)->getJson('/api/v1/study-materials')
            ->assertOk()->assertJsonMissing(['audience' => 'premium']);

        $this->asUser($tutorial)->getJson('/api/v1/study-materials')
            ->assertOk()
            ->assertJsonFragment(['audience' => 'premium'])
            ->assertJsonFragment(['audience' => 'tutorial']);

        $this->asUser($assigned)->getJson('/api/v1/study-materials')
            ->assertOk()->assertJsonFragment(['audience' => 'specific']);
    }

    // ---------------------------------------------------------------
    // STORE / UPDATE — audience validation + assignment sync
    // ---------------------------------------------------------------

    public function test_store_exam_with_audience_and_specific_assignment(): void
    {
        $role = \App\Models\Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin', 'slug' => 'admin', 'description' => 'Administrator']
        );
        $admin = User::factory()->create(['role_id' => $role->id]);

        $category = ExamCategory::create(['name' => 'Cat', 'slug' => 'cat']);
        $student = $this->makeUser('free');

        Sanctum::actingAs($admin, ['*']);

        $this->postJson('/api/v1/exams', [
            'exam_title' => 'New Specific Exam',
            'category_id' => $category->id,
            'total_time' => 60,
            'audience' => 'specific',
            'audience_user_ids' => [$student->id],
        ])->assertCreated();

        $exam = Exam::where('exam_title', 'New Specific Exam')->first();
        $this->assertNotNull($exam);
        $this->assertEquals('specific', $exam->audience);
        $this->assertTrue($exam->isAssignedToUser($student));

        // The assigned student can access; an unassigned one cannot
        $this->asUser($student)->getJson("/api/v1/exams/public/{$exam->id}")->assertOk();
    }
}
