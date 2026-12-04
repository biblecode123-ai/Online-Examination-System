<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliateRegistrationWorkflowTest extends TestCase
{
    use RefreshDatabase, \Tests\Traits\SkipsOnSqliteForeignKeys {
        \Tests\Traits\SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    protected User $admin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->student = User::factory()->create(['role' => 'student']);

        // Ensure the promoter role exists
        Role::firstOrCreate(
            ['slug' => 'promoter'],
            ['name' => 'Promoter', 'description' => 'Affiliate promoter', 'created_by' => 1]
        );
    }

    /** @test */
    public function user_can_submit_promoter_application()
    {
        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/apply', [
                'payment_email' => 'promoter@example.com',
                'payment_phone' => '+251911223344',
                'payment_method' => 'telebirr',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('affiliate_promoters', [
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        // Wallet should be auto-created
        $promoter = AffiliatePromoter::where('user_id', $this->student->id)->first();
        $this->assertDatabaseHas('affiliate_wallets', [
            'promoter_id' => $promoter->id,
        ]);
    }

    /** @test */
    public function user_can_check_application_status_when_not_applied()
    {
        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/affiliate/application-status');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'not_applied')
            ->assertJsonPath('can_apply', true);
    }

    /** @test */
    public function user_can_check_application_status_when_pending()
    {
        AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/affiliate/application-status');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('can_apply', false);
    }

    /** @test */
    public function user_cannot_apply_twice()
    {
        AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/apply', ['payment_email' => 'test@example.com']);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'Your promoter application is already pending review.');
    }

    /** @test */
    public function user_cannot_apply_if_already_active_promoter()
    {
        AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/apply', ['payment_email' => 'test@example.com']);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'You are already registered as an affiliate promoter.');
    }

    /** @test */
    public function user_can_withdraw_pending_application()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/withdraw-application');

        $response->assertStatus(200);
        $this->assertSoftDeleted('affiliate_promoters', ['id' => $promoter->id]);
    }

    /** @test */
    public function user_cannot_withdraw_active_application()
    {
        AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/withdraw-application');

        $response->assertStatus(422);
    }

    /** @test */
    public function guest_cannot_submit_application()
    {
        $response = $this->postJson('/api/v1/affiliate/apply', [
            'payment_email' => 'test@example.com',
        ]);

        $response->assertStatus(401);
    }

    /** @test */
    public function admin_can_approve_pending_application()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/approve-application");

        $response->assertStatus(200);

        $promoter->refresh();
        $this->assertEquals('active', $promoter->status);
        $this->assertNotNull($promoter->approved_at);
        $this->assertEquals($this->admin->id, $promoter->approved_by);
    }

    /** @test */
    public function admin_cannot_approve_already_active_promoter()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/approve-application");

        $response->assertStatus(422);
    }

    /** @test */
    public function admin_can_reject_pending_application_with_reason()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/reject-application", [
                'reason' => 'Incomplete payment information',
            ]);

        $response->assertStatus(200);

        $promoter->refresh();
        $this->assertEquals('rejected', $promoter->status);
        $this->assertStringContainsString('Incomplete payment', $promoter->notes);
    }

    /** @test */
    public function student_cannot_approve_or_reject_applications()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => User::factory()->create()->id,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/approve-application");

        $response->assertStatus(403);

        $response = $this->actingAs($this->student)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/reject-application", [
                'reason' => 'Not authorized',
            ]);

        $response->assertStatus(403);
    }

    /** @test */
    public function approval_assigns_promoter_role_to_user()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'pending',
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/approve-application");

        $promoterRole = Role::where('slug', 'promoter')->first();
        $this->assertNotNull($promoterRole);
        $this->assertEquals($promoterRole->id, $this->student->fresh()->role_id);
    }

    /** @test */
    public function promoter_can_see_application_status_as_active_after_approval()
    {
        $promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->student->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/affiliate/application-status');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'active');
    }
}
