<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliateFraudLog;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateSetting;
use App\Models\Affiliate\AffiliateWithdrawal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliateAuthorizationTest extends TestCase
{
    use RefreshDatabase, SkipsOnSqliteForeignKeys {
        SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    protected User $admin;
    protected User $student;
    protected User $encoder;
    protected AffiliatePromoter $promoter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->student = User::factory()->create(['role' => 'student']);
        $this->encoder = User::factory()->create(['role' => 'encoder']);
        $this->promoter = AffiliatePromoter::factory()->create();

        // Create test data
        AffiliateSetting::create(['key' => 'rpm', 'value' => '2.50', 'type' => 'float', 'is_active' => true, 'created_by' => 1]);
    }

    // ========== ADMIN ROUTES ==========

    /** @test */
    public function admin_can_access_all_admin_affiliate_endpoints()
    {
        $endpoints = [
            ['GET', '/api/v1/admin/affiliate/promoters'],
            ['GET', '/api/v1/admin/affiliate/links'],
            ['GET', '/api/v1/admin/affiliate/attributions'],
            ['GET', '/api/v1/admin/affiliate/commissions'],
            ['GET', '/api/v1/admin/affiliate/withdrawals'],
            ['GET', '/api/v1/admin/affiliate/fraud-logs'],
            ['GET', '/api/v1/admin/affiliate/settings'],
            ['GET', '/api/v1/admin/affiliate/analytics'],
        ];

        foreach ($endpoints as [$method, $url]) {
            $response = $this->actingAs($this->admin)->json($method, $url);
            $response->assertStatus(200);
        }
    }

    /** @test */
    public function non_admin_cannot_access_admin_affiliate_endpoints()
    {
        $endpoints = [
            'GET /api/v1/admin/affiliate/promoters',
            'GET /api/v1/admin/affiliate/links',
            'GET /api/v1/admin/affiliate/attributions',
            'GET /api/v1/admin/affiliate/commissions',
            'GET /api/v1/admin/affiliate/withdrawals',
            'GET /api/v1/admin/affiliate/fraud-logs',
            'GET /api/v1/admin/affiliate/settings',
            'GET /api/v1/admin/affiliate/analytics',
        ];

        foreach ([$this->student, $this->encoder] as $user) {
            foreach ($endpoints as $endpoint) {
                [$method, $url] = explode(' ', $endpoint, 2);
                $response = $this->actingAs($user)->json($method, $url);
                $response->assertStatus(403);
            }
        }
    }

    /** @test */
    public function admin_can_manage_promoters()
    {
        $targetUser = User::factory()->create();

        // Create
        $response = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/affiliate/promoters', ['user_id' => $targetUser->id]);
        $response->assertStatus(201);

        $promoter = AffiliatePromoter::where('user_id', $targetUser->id)->first();

        // Read
        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/affiliate/promoters/{$promoter->id}");
        $response->assertStatus(200);

        // Suspend
        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/suspend");
        $response->assertStatus(200);

        // Activate
        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/activate");
        $response->assertStatus(200);

        // Delete (soft)
        $response = $this->actingAs($this->admin)
            ->deleteJson("/api/v1/admin/affiliate/promoters/{$promoter->id}");
        $response->assertStatus(200);

        // Restore
        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/restore");
        $response->assertStatus(200);

        // Report
        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/affiliate/promoters/{$promoter->id}/report");
        $response->assertStatus(200);
    }

    /** @test */
    public function non_admin_cannot_manage_promoters()
    {
        $targetUser = User::factory()->create();

        $actions = [
            ['post', '/api/v1/admin/affiliate/promoters', ['user_id' => $targetUser->id]],
            ['post', '/api/v1/admin/affiliate/promoters/{id}/suspend'],
            ['post', '/api/v1/admin/affiliate/promoters/{id}/activate'],
            ['delete', '/api/v1/admin/affiliate/promoters/{id}'],
            ['post', '/api/v1/admin/affiliate/promoters/{id}/restore'],
        ];

        foreach ([$this->student, $this->encoder] as $user) {
            foreach ($actions as $action) {
                $method = $action[0];
                $url = str_replace('{id}', $this->promoter->id, $action[1]);
                $data = $action[2] ?? [];

                $response = $this->actingAs($user)->json($method, $url, $data);
                $response->assertStatus(403);
            }
        }
    }

    // ========== COMMISSION AUTHORIZATION ==========

    /** @test */
    public function only_admin_can_approve_reject_commissions()
    {
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 50, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Test',
        ]);

        // Student cannot approve
        $response = $this->actingAs($this->student)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");
        $response->assertStatus(403);

        // Student cannot reject
        $response = $this->actingAs($this->student)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/reject", ['reason' => 'No']);
        $response->assertStatus(403);

        // Admin can approve
        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");
        $response->assertStatus(200);
    }

    /** @test */
    public function only_admin_can_create_bonus_commissions()
    {
        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/admin/affiliate/commissions/bonus', [
                'promoter_id' => $this->promoter->id,
                'amount' => 100, 'description' => 'Bonus',
            ]);
        $response->assertStatus(403);

        $response = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/affiliate/commissions/bonus', [
                'promoter_id' => $this->promoter->id,
                'amount' => 100, 'description' => 'Admin bonus',
            ]);
        $response->assertStatus(201);
    }

    // ========== WITHDRAWAL AUTHORIZATION ==========

    /** @test */
    public function only_admin_can_manage_withdrawals()
    {
        $withdrawal = AffiliateWithdrawal::create([
            'promoter_id' => $this->promoter->id,
            'amount' => 100, 'payment_method' => 'telebirr', 'status' => 'pending',
        ]);

        $adminActions = [
            ['post', "/api/v1/admin/affiliate/withdrawals/{$withdrawal->id}/approve"],
            ['post', "/api/v1/admin/affiliate/withdrawals/{$withdrawal->id}/reject", ['reason' => 'No']],
            ['post', "/api/v1/admin/affiliate/withdrawals/{$withdrawal->id}/mark-paid", ['transaction_reference' => 'TXN']],
        ];

        foreach ([$this->student, $this->encoder] as $user) {
            foreach ($adminActions as $action) {
                $response = $this->actingAs($user)->json($action[0], $action[1], $action[2] ?? []);
                $response->assertStatus(403);
            }
        }

        foreach ($adminActions as $action) {
            $response = $this->actingAs($this->admin)->json($action[0], $action[1], $action[2] ?? []);
            $this->assertTrue(in_array($response->status(), [200, 422]), 'Expected 200 or 422, got ' . $response->status());
        }
    }

    // ========== FRAUD LOG AUTHORIZATION ==========

    /** @test */
    public function only_admin_can_manage_fraud_logs()
    {
        $log = AffiliateFraudLog::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'duplicate_ip', 'severity' => 'high',
            'risk_score' => 50, 'status' => 'open',
        ]);

        $response = $this->actingAs($this->student)
            ->postJson("/api/v1/admin/affiliate/fraud-logs/{$log->id}/resolve", [
                'resolution_notes' => 'Resolved', 'status' => 'resolved',
            ]);
        $response->assertStatus(403);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/fraud-logs/{$log->id}/resolve", [
                'resolution_notes' => 'False positive', 'status' => 'false_positive',
            ]);
        $response->assertStatus(200);
    }

    // ========== SETTINGS AUTHORIZATION ==========

    /** @test */
    public function only_admin_can_update_settings()
    {
        $response = $this->actingAs($this->student)
            ->putJson('/api/v1/admin/affiliate/settings/rpm', ['value' => '3.00', 'type' => 'float']);
        $response->assertStatus(403);

        $response = $this->actingAs($this->admin)
            ->putJson('/api/v1/admin/affiliate/settings/rpm', ['value' => '3.00', 'type' => 'float']);
        $response->assertStatus(200);
    }

    // ========== PROMOTER AUTHENTICATION ==========

    /** @test */
    public function unauthenticated_user_cannot_access_promoter_endpoints()
    {
        $endpoints = [
            'GET /api/v1/affiliate/dashboard',
            'GET /api/v1/affiliate/profile',
            'PUT /api/v1/affiliate/profile',
            'GET /api/v1/affiliate/links',
            'POST /api/v1/affiliate/links',
            'GET /api/v1/affiliate/commissions',
            'GET /api/v1/affiliate/wallet',
            'GET /api/v1/affiliate/withdrawals',
            'POST /api/v1/affiliate/withdrawals',
            'GET /api/v1/affiliate/referrals',
        ];

        foreach ($endpoints as $endpoint) {
            [$method, $url] = explode(' ', $endpoint, 2);
            $response = $this->json($method, $url);
            $response->assertStatus(401);
        }
    }

    /** @test */
    public function authenticated_user_cannot_access_non_promoter_endpoints_without_promoter_role()
    {
        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/affiliate/dashboard');

        // Should return 404 since student is not a promoter
        $response->assertStatus(404);
    }

    /** @test */
    public function any_authenticated_user_can_submit_application()
    {
        $response = $this->actingAs($this->student)
            ->postJson('/api/v1/affiliate/apply', ['payment_email' => 'test@example.com']);

        $response->assertStatus(201);

        // Encoder can also apply
        $response = $this->actingAs($this->encoder)
            ->postJson('/api/v1/affiliate/apply', ['payment_email' => 'encoder@example.com']);

        $response->assertStatus(201);
    }

    // ========== TRACKING PUBLIC ACCESS ==========

    /** @test */
    public function tracking_endpoint_is_public()
    {
        $response = $this->postJson('/api/v1/affiliate/track-click', ['code' => 'INVALID']);
        $response->assertStatus(200);
    }

    /** @test */
    public function application_status_is_authenticated_only()
    {
        // Unauthenticated
        $response = $this->getJson('/api/v1/affiliate/application-status');
        $response->assertStatus(401);

        // Authenticated
        $response = $this->actingAs($this->student)
            ->getJson('/api/v1/affiliate/application-status');
        $response->assertStatus(200);
    }

    // ========== PROMOTER ADMIN ENDPOINT OVERLAP ==========

    /** @test */
    public function admin_can_use_promoter_endpoints()
    {
        $promoter = AffiliatePromoter::factory()->create(['user_id' => $this->admin->id]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/affiliate/dashboard');
        $response->assertStatus(200);
    }

    /** @test */
    public function guest_cannot_track_without_code_validation()
    {
        $response = $this->postJson('/api/v1/affiliate/track-click', []);
        $response->assertStatus(422);
    }
}
