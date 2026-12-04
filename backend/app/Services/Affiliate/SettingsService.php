<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateSetting;
use Illuminate\Support\Facades\Cache;

class SettingsService
{
    protected string $cacheKey = 'affiliate_settings';

    /**
     * Get all settings as a key-value map, with caching.
     */
    public function getAll(): array
    {
        return Cache::remember($this->cacheKey, 3600, function () {
            return AffiliateSetting::active()
                ->get()
                ->mapWithKeys(fn ($setting) => [$setting->key => $setting])
                ->toArray();
        });
    }

    /**
     * Get a single setting value with type casting.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->getAll();

        if (!isset($settings[$key])) {
            return $default;
        }

        /** @var AffiliateSetting $setting */
        $setting = $settings[$key];

        return match ($setting->type) {
            'integer' => (int) $setting->value,
            'float' => (float) $setting->value,
            'boolean' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($setting->value, true),
            default => $setting->value,
        };
    }

    /**
     * Get RPM (Revenue Per Mille) from settings.
     */
    public function getRpm(): float
    {
        return (float) $this->get('rpm', 2.50);
    }

    /**
     * Get ad commission rate (percentage) from settings.
     */
    public function getAdCommissionRate(): float
    {
        return (float) $this->get('ad_commission_rate', 50);
    }

    /**
     * Get premium commission rate (percentage) from settings.
     */
    public function getPremiumCommissionRate(): float
    {
        return (float) $this->get('premium_commission_rate', 10);
    }

    /**
     * Get minimum withdrawal amount from settings.
     */
    public function getMinimumWithdrawal(): float
    {
        return (float) $this->get('minimum_withdrawal', 100);
    }

    /**
     * Get holding days (days before commission is released) from settings.
     */
    public function getHoldingDays(): int
    {
        return (int) $this->get('holding_days', 30);
    }

    /**
     * Get cookie lifetime in days from settings.
     */
    public function getCookieLifetime(): int
    {
        return (int) $this->get('cookie_lifetime', 30);
    }

    /**
     * Get minimum page views for revenue calculation from settings.
     */
    public function getMinimumPageViews(): int
    {
        return (int) $this->get('minimum_page_views', 100);
    }

    /**
     * Get minimum study minutes for engagement from settings.
     */
    public function getMinimumSessionMinutes(): int
    {
        return (int) $this->get('minimum_session_minutes', 10);
    }

    /**
     * Get fraud detection threshold from settings.
     */
    public function getFraudThreshold(): float
    {
        return (float) $this->get('fraud_threshold', 0.7);
    }

    /**
     * Update a setting value.
     */
    public function set(string $key, string $value, ?string $type = null): AffiliateSetting
    {
        $setting = AffiliateSetting::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value,
                'type' => $type ?? $this->inferType($value),
            ]
        );

        $this->clearCache();

        return $setting;
    }

    /**
     * Clear settings cache.
     */
    public function clearCache(): void
    {
        Cache::forget($this->cacheKey);
    }

    /**
     * Infer the type of a value.
     */
    protected function inferType(string $value): string
    {
        if (is_numeric($value)) {
            return str_contains($value, '.') ? 'float' : 'integer';
        }

        if (in_array(strtolower($value), ['true', 'false', '1', '0'])) {
            return 'boolean';
        }

        $json = json_decode($value, true);
        if ($json !== null && json_last_error() === JSON_ERROR_NONE) {
            return 'json';
        }

        return 'string';
    }
}
