<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * AdminAlertMonitor
 *
 * Checks key platform metrics against configurable thresholds and creates
 * in-app Notifications for admin users when thresholds are breached.
 *
 * Designed to be called from `php artisan alerts:check` (scheduled every 5 min).
 */
class AdminAlertMonitor
{
    /**
     * Default threshold configuration.
     * Keys are lowercase-slug identifiers, values are the threshold arrays.
     */
    private const DEFAULT_THRESHOLDS = [
        'error_rate_spike' => [
            'label'       => 'Error Rate Spike',
            'description' => 'HTTP 5xx responses exceed threshold in the last 5 minutes',
            'field'       => 'error_rate',
            'operator'    => '>',
            'value'       => 5,     // 5% error rate
            'cooldown'    => 15,    // minutes before re-alerting
            'severity'    => 'critical',
            'enabled'     => true,
        ],
        'revenue_drop' => [
            'label'       => 'Revenue Drop',
            'description' => 'MRR drops by more than the threshold compared to previous month',
            'field'       => 'mrr_change_pct',
            'operator'    => '<',
            'value'       => -20,   // 20% drop
            'cooldown'    => 1440,  // 24 hours
            'severity'    => 'warning',
            'enabled'     => true,
        ],
        'new_users_drop' => [
            'label'       => 'New User Signups Dropping',
            'description' => 'Monthly new user registrations drop significantly',
            'field'       => 'new_users_change_pct',
            'operator'    => '<',
            'value'       => -30,
            'cooldown'    => 1440,
            'severity'    => 'warning',
            'enabled'     => true,
        ],
        'exam_attempts_spike' => [
            'label'       => 'Exam Attempts Surge',
            'description' => 'Unusually high number of exam attempts (possible bot activity)',
            'field'       => 'attempts_change_pct',
            'operator'    => '>',
            'value'       => 200,    // 200% increase
            'cooldown'    => 60,
            'severity'    => 'info',
            'enabled'     => true,
        ],
        'zero_active_exams' => [
            'label'       => 'No Active Exams',
            'description' => 'Number of active exams dropped to zero',
            'field'       => 'active_exams',
            'operator'    => '==',
            'value'       => 0,
            'cooldown'    => 1440,
            'severity'    => 'critical',
            'enabled'     => true,
        ],
        'low_completion_rate' => [
            'label'       => 'Low Exam Completion Rate',
            'description' => 'Exam completion rate falls below threshold',
            'field'       => 'completion_rate',
            'operator'    => '<',
            'value'       => 20,    // 20% completion rate
            'cooldown'    => 1440,
            'severity'    => 'warning',
            'enabled'     => true,
        ],
        'no_premium_signups' => [
            'label'       => 'No Premium Signups Today',
            'description' => 'No new premium subscriptions in the last 24 hours',
            'field'       => 'premium_signups_today',
            'operator'    => '==',
            'value'       => 0,
            'cooldown'    => 1440,
            'severity'    => 'info',
            'enabled'     => true,
        ],
        'pending_questions_growth' => [
            'label'       => 'Pending Questions Accumulating',
            'description' => 'Number of unapproved questions exceeds threshold',
            'field'       => 'pending_questions',
            'operator'    => '>',
            'value'       => 50,
            'cooldown'    => 1440,
            'severity'    => 'info',
            'enabled'     => true,
        ],
    ];

    /**
     * Run all threshold checks.
     *
     * @param  array|null  $overrides  Optional threshold overrides [{key, value, operator, ...}]
     * @return array  Results summary
     */
    public function run(array $overrides = []): array
    {
        $thresholds = $this->resolveThresholds($overrides);
        $snapshot   = $this->captureMetricsSnapshot();
        $results    = [];
        $alerts     = [];

        foreach ($thresholds as $key => $cfg) {
            if (!($cfg['enabled'] ?? true)) {
                continue;
            }

            $current   = $snapshot[$cfg['field']] ?? null;
            $threshold = $cfg['value'];
            $breached  = $this->isBreached($current, $threshold, $cfg['operator']);

            $results[$key] = [
                'field'    => $cfg['field'],
                'current'  => $current,
                'expected' => $threshold,
                'operator' => $cfg['operator'],
                'breached' => $breached,
            ];

            if ($breached && !$this->isOnCooldown($key, $cfg['cooldown'] ?? 15)) {
                $alert = $this->createAlert($key, $cfg, $current);
                if ($alert) {
                    $alerts[] = $alert;
                    $this->setCooldown($key);
                }
            }
        }

    

        return [
            'checked'      => count($results),
            'breached'     => count(array_filter($results, fn($r) => $r['breached'])),
            'alerts_created' => count($alerts),
            'results'      => $results,
            'snapshot'     => $snapshot,
        ];
    }

    /**
     * Capture current platform metrics snapshot.
     */
    public function captureMetricsSnapshot(): array
    {
        $totalUsers    = (int) User::count();
        $totalExams    = (int) \App\Models\Exam::count();
        $activeExams   = (int) \App\Models\Exam::where('is_active', true)->count();

        $totalAttempts = (int) \App\Models\ExamAttempt::count();
        $completedAttempts = (int) \App\Models\ExamAttempt::where('status', 'completed')->count();

        $pendingQuestions = (int) \App\Models\Question::where(function ($q) {
            $q->whereNull('approved')->orWhere('approved', false);
        })->count();

        $currentMonthNewUsers = (int) User::where('created_at', '>=', now()->startOfMonth())->count();
        $currentMonthAttempts = (int) \App\Models\ExamAttempt::where('created_at', '>=', now()->startOfMonth())->count();

        return [
            'error_rate'           => $this->getRecentErrorRate(),
            // BI service removed — MRR trend is no longer tracked; keep 0 so
            // the revenue_drop alert never fires on missing data.
            'mrr_change_pct'       => 0,
            'new_users_change_pct' => $this->computeChangePct(
                $currentMonthNewUsers,
                $this->getPreviousMonthNewUsers()
            ),
            'attempts_change_pct'  => $this->computeChangePct(
                $currentMonthAttempts,
                $this->getPreviousMonthAttempts()
            ),
            'active_exams'          => $activeExams,
            'completion_rate'       => $totalAttempts > 0
                ? round(($completedAttempts / $totalAttempts) * 100, 1)
                : 0,
            'premium_signups_today' => $this->getTodayPremiumSignups(),
            'pending_questions'     => $pendingQuestions,
            'total_users'           => $totalUsers,
            'total_exams'           => $totalExams,
        ];
    }

    // ──────────────────────────────────────────────
    //  Private helpers
    // ──────────────────────────────────────────────

    private function resolveThresholds(array $overrides): array
    {
        $thresholds = self::DEFAULT_THRESHOLDS;
        foreach ($overrides as $override) {
            $key = $override['key'] ?? null;
            if ($key && isset($thresholds[$key])) {
                $thresholds[$key] = array_merge($thresholds[$key], $override);
            }
        }
        return $thresholds;
    }

    private function isBreached(mixed $current, mixed $threshold, string $operator): bool
    {
        if ($current === null) return false;
        return match ($operator) {
            '>'  => $current > $threshold,
            '<'  => $current < $threshold,
            '>=' => $current >= $threshold,
            '<=' => $current <= $threshold,
            '==' => (string) $current === (string) $threshold,
            '!=' => (string) $current !== (string) $threshold,
            default => false,
        };
    }

    private function isOnCooldown(string $key, int $cooldownMinutes): bool
    {
        if ($cooldownMinutes <= 0) return false;
        return Cache::has("alert_cooldown:{$key}");
    }

    private function setCooldown(string $key): void
    {
        $ttl = self::DEFAULT_THRESHOLDS[$key]['cooldown'] ?? 15;
        Cache::put("alert_cooldown:{$key}", true, now()->addMinutes($ttl));
    }

    private function getRecentErrorRate(): float
    {
        // Count 5xx in recent activity logs as a proxy
        try {
            $total   = \App\Models\UserActivityLog::where('created_at', '>=', now()->subHours(1))->count();
            $errors  = \App\Models\UserActivityLog::where('created_at', '>=', now()->subHours(1))
                ->where('activity_type', 'like', 'error_%')
                ->count();
            return $total > 0 ? round(($errors / $total) * 100, 1) : 0;
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function getPreviousMonthNewUsers(): int
    {
        $start = now()->subMonth()->startOfMonth();
        $end   = now()->subMonth()->endOfMonth();
        try {
            return \App\Models\User::whereBetween('created_at', [$start, $end])->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function getPreviousMonthAttempts(): int
    {
        $start = now()->subMonth()->startOfMonth();
        $end   = now()->subMonth()->endOfMonth();
        try {
            return \App\Models\ExamAttempt::whereBetween('created_at', [$start, $end])->count();
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function getTodayPremiumSignups(): int
    {
        try {
            return \App\Models\SubscriptionPayment::where('status', 'approved')
                ->whereDate('created_at', today())
                ->distinct('user_id')
                ->count('user_id');
        } catch (\Exception $e) {
            return 0;
        }
    }

    private function computeChangePct(float $current, float $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100 : 0;
        }
        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function createAlert(string $key, array $cfg, mixed $current): ?Notification
    {
        $admins = User::whereHas('role', fn($q) => $q->where('slug', 'admin'))
            ->where('is_active', true)
            ->get();

        if ($admins->isEmpty()) return null;

        $severityLabel = ucfirst($cfg['severity'] ?? 'info');
        $icon          = match ($cfg['severity'] ?? 'info') {
            'critical' => '🔴',
            'warning'  => '🟡',
            default    => '🔵',
        };

        $message = sprintf(
            '%s %s: %s (current: %s, threshold: %s %s)',
            $icon,
            $cfg['label'],
            $cfg['description'],
            $current,
            $cfg['operator'],
            $cfg['value']
        );

        $created = 0;
        foreach ($admins as $admin) {
            try {
                Notification::create([
                    'user_id' => $admin->id,
                    'title'   => "{$icon} {$severityLabel}: {$cfg['label']}",
                    'message' => $message,
                    'type'    => "alert.{$key}",
                    'data'    => [
                        'alert_key'  => $key,
                        'severity'   => $cfg['severity'] ?? 'info',
                        'field'      => $cfg['field'],
                        'current'    => $current,
                        'threshold'  => $cfg['value'],
                        'operator'   => $cfg['operator'],
                        'checked_at' => now()->toIso8601String(),
                    ],
                ]);
                $created++;
            } catch (\Exception $e) {
                Log::warning("Failed to create alert notification for admin {$admin->id}: {$e->getMessage()}");
            }
        }

        // Also log the alert
        Log::info("AlertMonitor: {$cfg['label']} breached — {$message}");

        return $created > 0 ? $admins->first()->notifications()->latest()->first() : null;
    }
}
