<?php

namespace App\Services;

use App\Models\PointsLedger;
use App\Models\PointsSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PointService
{
    /**
     * Get points setting value by key.
     */
    public function getSetting(string $key, $default = null)
    {
        return Cache::remember("points_setting:{$key}", 3600, function () use ($key, $default) {
            $setting = PointsSetting::active()->where('key', $key)->first();
            return $setting ? $this->parseValue($setting->value) : $default;
        });
    }

    /**
     * Parse setting value (handles JSON, integers, etc).
     */
    protected function parseValue($value)
    {
        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    /**
     * Every streak milestone as [day => bonus_xp], merged over the built-in
     * 3/7/30 defaults. Reads ANY active points_settings key of the form
     * xp_streak_day_N, so a new milestone (e.g. day 14) is pure configuration
     * — no code change needed in the award path or /quiz-engine/me.
     */
    public function getStreakMilestones(): array
    {
        return Cache::remember('points_setting:streak_milestones', 3600, function () {
            $defaults = [3 => 50, 7 => 150, 30 => 500];

            // Note: `_` is a LIKE single-char wildcard, so the loose pattern
            // can match near-misses (e.g. xp_streak_day3); the regex below is
            // the exact-shape gate that enforces the xp_streak_day_N contract.
            $configured = PointsSetting::active()
                ->where('key', 'like', 'xp_streak_day%')
                ->get()
                ->mapWithKeys(function (PointsSetting $setting) {
                    if (!preg_match('/^xp_streak_day_(\d+)$/', $setting->key, $m)) {
                        return [];
                    }
                    return [(int) $m[1] => (int) $this->parseValue($setting->value)];
                })
                // Day validation only — a configured 0 must stay 0 (it is how
                // an admin disables a milestone; the old per-day getSetting
                // returned 0, never the default). array_replace keeps it.
                ->filter(fn ($bonus, $day) => $day > 0)
                ->all();

            $milestones = array_replace($defaults, $configured);
            ksort($milestones);

            return $milestones;
        });
    }

    /**
     * Get user's total points.
     */
    public function getUserPoints(User $user): int
    {
        return Cache::remember("user_points:{$user->id}", 300, function () use ($user) {
            return (int) $user->pointsLedger()->sum('points');
        });
    }

    /**
     * Award points to a user.
     */
    public function awardPoints(User $user, string $sourceType, ?int $sourceId = null, array $meta = []): int
    {
        $points = $this->calculatePoints($sourceType, $meta);
        
        if ($points <= 0) {
            return 0;
        }

        // Apply daily caps if configured
        if (!$this->checkDailyCap($user, $sourceType, $points)) {
            return 0;
        }

        DB::beginTransaction();
        try {
            PointsLedger::create([
                'user_id' => $user->id,
                'points' => $points,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'meta' => $meta,
            ]);

            // Clear user points cache
            Cache::forget("user_points:{$user->id}");
            
            DB::commit();
            return $points;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Deduct points from a user.
     */
    public function deductPoints(User $user, int $points, string $sourceType, ?int $sourceId = null, array $meta = []): int
    {
        if ($points <= 0) {
            return 0;
        }

        $currentPoints = $this->getUserPoints($user);
        if ($currentPoints < $points) {
            throw new \Exception("Insufficient points. Current: {$currentPoints}, Required: {$points}");
        }

        DB::beginTransaction();
        try {
            PointsLedger::create([
                'user_id' => $user->id,
                'points' => -$points,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'meta' => $meta,
            ]);

            // Clear user points cache
            Cache::forget("user_points:{$user->id}");
            
            DB::commit();
            return $points;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Calculate points for a source type based on settings.
     */
    protected function calculatePoints(string $sourceType, array $meta = []): int
    {
        $settingKey = "points_{$sourceType}";
        $basePoints = (int) $this->getSetting($settingKey, 0);

        // Apply multipliers if configured
        $multiplierKey = "multiplier_{$sourceType}";
        $multiplier = (float) $this->getSetting($multiplierKey, 1.0);

        return (int) ($basePoints * $multiplier);
    }

    /**
     * Check if user has reached daily cap for this source type.
     */
    protected function checkDailyCap(User $user, string $sourceType, int $pointsToAdd): bool
    {
        $capKey = "daily_cap_{$sourceType}";
        $dailyCap = (int) $this->getSetting($capKey, 0);

        if ($dailyCap <= 0) {
            return true; // No cap
        }

        $todayEarned = PointsLedger::where('user_id', $user->id)
            ->where('source_type', $sourceType)
            ->whereDate('created_at', today())
            ->sum('points');

        return ($todayEarned + $pointsToAdd) <= $dailyCap;
    }

    /**
     * Get user's points history.
     */
    public function getPointsHistory(User $user, int $limit = 50)
    {
        return PointsLedger::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Clear points settings cache.
     */
    public function clearSettingsCache(): void
    {
        Cache::forget('points_setting:streak_milestones');
        Cache::forget('points_setting:*');
    }
}
