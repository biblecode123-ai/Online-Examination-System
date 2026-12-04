<?php

namespace App\Console\Commands;

use App\Services\AdminAlertMonitor;
use Illuminate\Console\Command;

class CheckAlerts extends Command
{
    protected $signature = 'alerts:check
        {--key= : Run only a specific alert key}
        {--dry-run : Print what would be alerted without creating notifications}';

    protected $description = 'Check BI metric thresholds and create admin alert notifications';

    public function handle(AdminAlertMonitor $monitor): int
    {
        $this->info('🔍 AdminAlertMonitor: checking thresholds...');

        $overrides = [];
        if ($key = $this->option('key')) {
            $overrides[] = ['key' => $key, 'enabled' => true];
        }

        $result = $monitor->run($overrides);

        $this->line("  Metrics checked: {$result['checked']}");
        $this->line("  Thresholds breached: {$result['breached']}");

        if ($this->option('dry-run')) {
            $this->warn('  DRY RUN — no notifications created');
            foreach ($result['results'] as $key => $r) {
                $status = $r['breached'] ? '⚠️ BREACHED' : '✅ OK';
                $this->line("    {$status}: {$r['field']} = {$r['current']} ({$r['operator']} {$r['expected']})");
            }
            return Command::SUCCESS;
        }

        $this->line("  Alerts created: {$result['alerts_created']}");

        foreach ($result['results'] as $key => $r) {
            if ($r['breached']) {
                $this->warn("    ⚠️ {$key}: {$r['field']} = {$r['current']} (threshold {$r['operator']} {$r['expected']})");
            }
        }

        if ($result['breached'] === 0) {
            $this->info('  ✅ All metrics within normal range.');
        }

        return Command::SUCCESS;
    }
}
