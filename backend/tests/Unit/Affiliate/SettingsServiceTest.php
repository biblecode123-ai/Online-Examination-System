<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliateSetting;
use App\Services\Affiliate\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    protected SettingsService $settingsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsService = app(SettingsService::class);
    }

    /** @test */
    public function it_returns_default_value_when_setting_not_found()
    {
        $value = $this->settingsService->get('non_existent_key', 'default_value');
        $this->assertEquals('default_value', $value);
    }

    /** @test */
    public function it_can_create_and_retrieve_a_setting()
    {
        AffiliateSetting::create([
            'key' => 'test_key',
            'value' => '50',
            'type' => 'integer',
            'is_active' => true,
            'created_by' => 1,
        ]);

        $value = $this->settingsService->get('test_key');
        $this->assertEquals(50, $value);
    }

    /** @test */
    public function it_casts_values_correctly()
    {
        AffiliateSetting::create([
            'key' => 'test_float',
            'value' => '2.50',
            'type' => 'float',
            'is_active' => true,
            'created_by' => 1,
        ]);
        AffiliateSetting::create([
            'key' => 'test_bool',
            'value' => 'true',
            'type' => 'boolean',
            'is_active' => true,
            'created_by' => 1,
        ]);

        $this->assertEquals(2.5, $this->settingsService->get('test_float'));
        $this->assertTrue($this->settingsService->get('test_bool'));
    }

    /** @test */
    public function it_returns_configured_rpm()
    {
        AffiliateSetting::factory()->rpm()->create();

        $this->assertEquals(2.50, $this->settingsService->getRpm());
    }

    /** @test */
    public function it_returns_default_rpm_when_not_configured()
    {
        $this->assertEquals(2.50, $this->settingsService->getRpm());
    }

    /** @test */
    public function it_clears_cache_after_update()
    {
        AffiliateSetting::create([
            'key' => 'test_value',
            'value' => 'original',
            'type' => 'string',
            'is_active' => true,
            'created_by' => 1,
        ]);

        $this->assertEquals('original', $this->settingsService->get('test_value'));

        $this->settingsService->set('test_value', 'updated');

        $this->assertEquals('updated', $this->settingsService->get('test_value'));
    }

    /** @test */
    public function it_returns_premium_commission_rate()
    {
        AffiliateSetting::factory()->premiumCommissionRate()->create();

        $this->assertEquals(10, $this->settingsService->getPremiumCommissionRate());
    }

    /** @test */
    public function it_returns_ad_commission_rate()
    {
        AffiliateSetting::factory()->adCommissionRate()->create();

        $this->assertEquals(50, $this->settingsService->getAdCommissionRate());
    }
}
