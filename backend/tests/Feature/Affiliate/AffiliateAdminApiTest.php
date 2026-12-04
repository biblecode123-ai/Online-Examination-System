<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliateAdminApiTest extends TestCase
{
    use RefreshDatabase, SkipsOnSqliteForeignKeys {
        SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    protected User $admin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->student = User::factory()->create(['role' => 'student']);
    }

    /** @test */
    public function admin_can_list_promoters()
    {
        AffiliatePromoter::factory()->count(3)->create();

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/promoters');

        $response->assertStatus(200)
            ->assertJsonStructure(['data', 'meta']);
    }

    /** @test */
    public function non_admin_cannot_list_promoters()
    {
        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/admin/affiliate/promoters');

        $response->assertStatus(403);
    }

    /** @test */
    public function admin_can_create_promoter()
    {
        $user = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/affiliate/promoters', [
                'user_id' => $user->id,
                'payment_email' => 'promo@example.com',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.user_id', $user->id);

        $this->assertDatabaseHas('affiliate_promoters', [
            'user_id' => $user->id,
        ]);

        $promoter = \App\Models\Affiliate\AffiliatePromoter::where('user_id', $user->id)->first();
        $this->assertDatabaseHas('affiliate_wallets', [
            'promoter_id' => $promoter->id,
        ]);
    }

    /** @test */
    public function admin_can_suspend_promoter()
    {
        $promoter = AffiliatePromoter::factory()->create(['status' => 'active']);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/suspend");

        $response->assertStatus(200);
        $this->assertEquals('suspended', $promoter->fresh()->status);
    }

    /** @test */
    public function admin_can_activate_promoter()
    {
        $promoter = AffiliatePromoter::factory()->suspended()->create();

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/activate");

        $response->assertStatus(200);
        $this->assertEquals('active', $promoter->fresh()->status);
    }

    /** @test */
    public function admin_can_delete_and_restore_promoter()
    {
        $promoter = AffiliatePromoter::factory()->create();

        $response = $this->actingAs($this->admin)
            ->deleteJson("/api/v1/admin/affiliate/promoters/{$promoter->id}");

        $response->assertStatus(200);
        $this->assertSoftDeleted('affiliate_promoters', ['id' => $promoter->id]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/restore");

        $response->assertStatus(200);
        $this->assertDatabaseHas('affiliate_promoters', [
            'id' => $promoter->id,
            'deleted_at' => null,
        ]);
    }

    /** @test */
    public function admin_can_manage_settings()
    {
        // Create an initial setting
        AffiliateSetting::create([
            'key' => 'rpm',
            'value' => '2.50',
            'type' => 'float',
            'is_active' => true,
            'created_by' => 1,
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/settings');

        $response->assertStatus(200);

        // Update setting
        $response = $this->actingAs($this->admin)
            ->putJson('/api/v1/admin/affiliate/settings/rpm', [
                'value' => '3.00',
                'type' => 'float',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('3.00', \App\Models\Affiliate\AffiliateSetting::where('key', 'rpm')->first()->value);
    }

    /** @test */
    public function admin_can_view_analytics()
    {
        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/analytics');

        $response->assertStatus(200);
    }
}
