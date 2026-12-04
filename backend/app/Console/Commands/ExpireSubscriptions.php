<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ExpireSubscriptions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscriptions:expire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire subscriptions that have passed their end_date and remove premium status from expired users';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Checking for expired subscriptions...');

        try {
            // Expire subscriptions whose end_date has passed
            $subscriptionCount = Subscription::where('status', 'active')
                ->where('end_date', '<', now())
                ->update(['status' => 'expired']);

            // Expire users whose premium_expires_at has passed
            $expiredUsers = User::where('is_premium', true)
                ->where('premium_expires_at', '<', now())
                ->get();

            $userCount = $expiredUsers->count();

            foreach ($expiredUsers as $user) {
                $user->update([
                    'is_premium' => false,
                    'premium_started_at' => null,
                    'premium_expires_at' => null,
                ]);
            }

            // Race condition cleanup: users with is_premium=true but no active subscription
            $orphanedUsers = User::where('is_premium', true)
                ->whereDoesntHave('subscriptions', function ($q) {
                    $q->where('status', 'active')->where('end_date', '>', now());
                })
                ->where(function ($q) {
                    $q->whereNull('premium_expires_at')
                      ->orWhere('premium_expires_at', '<', now());
                })
                ->get();

            $orphanedCount = $orphanedUsers->count();

            foreach ($orphanedUsers as $user) {
                $user->update([
                    'is_premium' => false,
                    'premium_started_at' => null,
                    'premium_expires_at' => null,
                ]);
            }

            $this->info("Expired {$subscriptionCount} subscription(s).");
            $this->info("Expired premium for {$userCount} user(s) (expired_at).");
            $this->info("Cleaned up {$orphanedCount} orphaned premium user(s).");

            Log::info('Subscription expiry check completed', [
                'subscriptions_expired' => $subscriptionCount,
                'users_expired' => $userCount,
                'orphaned_cleaned' => $orphanedCount,
            ]);

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to expire subscriptions: ' . $e->getMessage());
            Log::error('Subscription expiry command failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
