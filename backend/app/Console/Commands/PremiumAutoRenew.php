<?php

namespace App\Console\Commands;

use App\Services\PremiumService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PremiumAutoRenew extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'premium:auto-renew';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-renew points-unlocked premium subscriptions by deducting points from user balances';

    /**
     * Execute the console command.
     */
    public function handle(PremiumService $premiumService): int
    {
        $this->info('Checking for premium auto-renewals...');

        try {
            $results = $premiumService->processAutoRenewals();

            $this->info("Checked: {$results['checked']} rewards");
            $this->info("Renewed: {$results['renewed']} rewards");
            $this->info("Insufficient points: {$results['insufficient_points']} rewards");

            if ($results['failed'] > 0) {
                $this->warn("Failed: {$results['failed']} rewards");
            }

            if (!empty($results['errors'])) {
                foreach ($results['errors'] as $error) {
                    $this->error("Reward #{$error['reward_id']}: {$error['error']}");
                }
            }

            Log::info('Premium auto-renew check completed', $results);

            $this->newLine();
            $this->table(
                ['Metric', 'Count'],
                [
                    ['Rewards checked', $results['checked']],
                    ['Auto-renewed', $results['renewed']],
                    ['Insufficient points', $results['insufficient_points']],
                    ['Failed', $results['failed']],
                ]
            );

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Auto-renew check failed: ' . $e->getMessage());
            Log::error('Premium auto-renew command failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
