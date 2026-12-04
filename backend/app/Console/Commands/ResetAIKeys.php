<?php

namespace App\Console\Commands;

use App\Models\AIApiKey;
use App\Models\AIRequestLog;
use Illuminate\Console\Command;

/**
 * Reset AI API key cooldowns, failure counts, and daily usage counters.
 *
 * Run daily (e.g. at midnight) so keys are fresh each day. Also cleans
 * up old request logs older than 30 days.
 *
 * Usage:
 *   php artisan ai:reset-keys
 *   php artisan ai:reset-keys --dry-run   # preview without writing
 *   php artisan ai:reset-keys --force      # skip confirmation
 */
class ResetAIKeys extends Command
{
    protected $signature = 'ai:reset-keys
                            {--dry-run : Preview changes without writing to the database}
                            {--force : Skip confirmation prompt}';

    protected $description = 'Reset AI API key cooldowns, failure counts, and daily usage; prune old request logs';

    public function handle(): int
    {
        $dryRun = $this->option('dry-run');
        $force = $this->option('force');

        if ($dryRun) {
            $this->newLine();
            $this->info('🔍 DRY RUN — no changes will be written');
        }

        // ── 1. Reset cooldowns & failure counts ──────────────────────
        $keys = AIApiKey::all();
        $resetCount = 0;

        foreach ($keys as $key) {
            $changes = [];

            // Clear expired or active cooldowns
            if ($key->cooldown_until !== null) {
                $changes['cooldown_until'] = null;
            }

            // Reset failure count (exponential cooldown resets each day)
            if ($key->failure_count > 0) {
                $changes['failure_count'] = 0;
                $changes['last_failed_at'] = null;
            }

            if (!empty($changes)) {
                $resetCount++;
                $keyLabel = $key->name ?? $key->id;
                $providerSlug = $key->provider?->slug ?? 'unknown';

                if ($dryRun) {
                    $this->line("  Would reset: [{$providerSlug}] {$keyLabel}" .
                        (isset($changes['cooldown_until']) ? ' (cooldown cleared)' : '') .
                        (isset($changes['failure_count']) ? " (failures: {$key->failure_count} → 0)" : '')
                    );
                } else {
                    $key->update($changes);
                    $this->line("  ✅ Reset: [{$providerSlug}] {$keyLabel}" .
                        (isset($changes['cooldown_until']) ? ' (cooldown cleared)' : '') .
                        (isset($changes['failure_count']) ? " (failures: {$key->failure_count} → 0)" : '')
                    );
                }
            }
        }

        $this->newLine();
        $this->info("Cooldowns & failures: {$resetCount}/" . $keys->count() . " keys reset");

        // ── 2. Reset daily usage counters ────────────────────────────
        $dailyReset = $dryRun ? '(dry run)' : '';
        if ($dryRun) {
            $count = AIApiKey::where('used_today', '>', 0)->count();
            $this->info("Daily usage: would reset {$count} keys");
        } else {
            $count = AIApiKey::where('used_today', '>', 0)->update(['used_today' => 0]);
            $this->info("Daily usage: reset {$count} keys (used_today → 0)");
        }

        // ── 3. Reset monthly usage on 1st of month ───────────────────
        $isFirstOfMonth = now()->day === 1;
        if ($isFirstOfMonth) {
            if ($dryRun) {
                $count = AIApiKey::where('used_this_month', '>', 0)->count();
                $this->info("Monthly usage (1st of month): would reset {$count} keys");
            } else {
                $count = AIApiKey::where('used_this_month', '>', 0)->update(['used_this_month' => 0]);
                $this->info("Monthly usage (1st of month): reset {$count} keys (used_this_month → 0)");
            }
        }

        // ── 4. Prune old AI request logs (keep 30 days) ──────────────
        $pruneDays = 30;
        $cutoff = now()->subDays($pruneDays);

        if ($dryRun) {
            $pruneCount = AIRequestLog::where('created_at', '<', $cutoff)->count();
        } else {
            $pruneCount = AIRequestLog::where('created_at', '<', $cutoff)->delete();
        }
        $this->info("Request logs: {$pruneCount} entries older than {$pruneDays} days " . ($dryRun ? 'would be deleted' : 'pruned'));

        // ── 5. Summary ───────────────────────────────────────────────
        $this->newLine();
        if ($dryRun) {
            $this->warn('🔍 DRY RUN complete — no changes were written. Run without --dry-run to apply.');
        } else {
            $this->info('✅ AI key reset complete. Run this daily via cron:');
            $this->line('   php artisan ai:reset-keys --force');
        }

        return Command::SUCCESS;
    }
}
