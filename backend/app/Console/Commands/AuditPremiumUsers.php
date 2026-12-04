<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AuditPremiumUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'audit:premium-users
                            {--csv : Output as CSV instead of a table}
                            {--paying : Show paying users instead of non-paying}
                            {--limit=50 : Maximum rows to display}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Find premium users who have never made an approved payment';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Auditing premium users...');

        try {
            $totalPremium = User::where('is_premium', true)->count();
            $totalPaying = User::where('is_premium', true)
                ->whereExists(function ($q) {
                    $q->select(DB::raw(1))
                      ->from('subscription_payments')
                      ->whereColumn('subscription_payments.user_id', 'users.id')
                      ->where('subscription_payments.status', 'approved');
                })->count();
            $totalNonPaying = $totalPremium - $totalPaying;

            $this->newLine();
            $this->components->twoColumnDetail('<fg=cyan>Total premium users</>', (string) $totalPremium);
            $this->components->twoColumnDetail('<fg=green>With approved payments</>', (string) $totalPaying);
            $this->components->twoColumnDetail('<fg=yellow>Without approved payments</>', (string) $totalNonPaying);
            $this->newLine();

            if ($totalPremium === 0) {
                $this->warn('No premium users found.');
                return Command::SUCCESS;
            }

            $limit = (int) $this->option('limit');
            $showPaying = (bool) $this->option('paying');

            // Build the query
            $query = User::where('is_premium', true)
                ->select([
                    'users.id',
                    'users.name',
                    'users.email',
                    'users.phone_number',
                    'users.is_premium',
                    'users.premium_expires_at',
                    'users.created_at',
                    DB::raw("(SELECT COUNT(*) FROM subscription_payments WHERE subscription_payments.user_id = users.id AND subscription_payments.status = 'approved') as total_payments"),
                    DB::raw("(SELECT COALESCE(SUM(amount), 0) FROM subscription_payments WHERE subscription_payments.user_id = users.id AND subscription_payments.status = 'approved') as total_paid"),
                    DB::raw("(SELECT MAX(created_at) FROM subscription_payments WHERE subscription_payments.user_id = users.id AND subscription_payments.status = 'approved') as last_payment_at"),
                ]);

            if ($showPaying) {
                $query->having('total_payments', '>', 0);
            } else {
                $query->having('total_payments', '=', 0);
            }

            $users = $query->orderBy('users.created_at', 'desc')
                ->limit($limit)
                ->get();

            if ($users->isEmpty()) {
                $this->info($showPaying
                    ? 'No paying premium users found matching the criteria.'
                    : 'All premium users have made at least one payment. Great!');
                return Command::SUCCESS;
            }

            $rows = $users->map(function ($user) {
                return [
                    $user->id,
                    $user->name ?? '(no name)',
                    $user->email ?? '(no email)',
                    $user->phone_number ?? '-',
                    $user->premium_expires_at?->format('Y-m-d') ?? '-',
                    $user->total_payments,
                    number_format((float) $user->total_paid, 2),
                    $user->last_payment_at
                        ? \Carbon\Carbon::parse($user->last_payment_at)->format('Y-m-d')
                        : '-',
                    $user->created_at?->format('Y-m-d'),
                ];
            });

            $headers = ['ID', 'Name', 'Email', 'Phone', 'Expires', 'Payments', 'Total Paid', 'Last Payment', 'Registered'];

            if ($this->option('csv')) {
                $this->line(implode(',', $headers));
                foreach ($rows as $row) {
                    $this->line(implode(',', array_map(fn($v) => '"' . str_replace('"', '""', $v) . '"', $row)));
                }
            } else {
                $this->table($headers, $rows);
            }

            $this->newLine();
            $this->components->twoColumnDetail('Rows shown', (string) count($rows));
            $this->components->twoColumnDetail('Total premium users', (string) $totalPremium);

            Log::info('Premium user audit completed', [
                'total_premium' => $totalPremium,
                'paying' => $totalPaying,
                'non_paying' => $totalNonPaying,
                'shown' => count($rows),
            ]);

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to audit premium users: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            Log::error('Premium user audit command failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return Command::FAILURE;
        }
    }
}
