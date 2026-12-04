<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\User;
use App\Policies\Affiliate\AffiliatePromoterPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AffiliatePromoterPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected AffiliatePromoterPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new AffiliatePromoterPolicy();
    }

    /** @test */
    public function admin_can_view_any_promoters()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertTrue($this->policy->viewAny($admin));
    }

    /** @test */
    public function student_cannot_view_any_promoters()
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->assertFalse($this->policy->viewAny($student));
    }

    /** @test */
    public function admin_can_create_promoters()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->assertTrue($this->policy->create($admin));
    }

    /** @test */
    public function student_cannot_create_promoters()
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->assertFalse($this->policy->create($student));
    }

    /** @test */
    public function admin_can_update_any_promoter()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $promoter = AffiliatePromoter::factory()->create();
        $this->assertTrue($this->policy->update($admin, $promoter));
    }

    /** @test */
    public function admin_can_delete_promoter()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $promoter = AffiliatePromoter::factory()->create();
        $this->assertTrue($this->policy->delete($admin, $promoter));
    }

    /** @test */
    public function student_cannot_delete_promoter()
    {
        $student = User::factory()->create(['role' => 'student']);
        $promoter = AffiliatePromoter::factory()->create();
        $this->assertFalse($this->policy->delete($student, $promoter));
    }

    /** @test */
    public function admin_can_restore_soft_deleted_promoter()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $promoter = AffiliatePromoter::factory()->create();
        $this->assertTrue($this->policy->restore($admin, $promoter));
    }

    /** @test */
    public function admin_can_force_delete_promoter()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $promoter = AffiliatePromoter::factory()->create();
        $this->assertTrue($this->policy->forceDelete($admin, $promoter));
    }
}
