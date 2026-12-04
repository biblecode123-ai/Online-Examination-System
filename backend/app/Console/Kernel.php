<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        \App\Console\Commands\AnalyzeOrphanedRecords::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // --- QUIZ (Quiz as Exam Category) ---
        // Auto-finalize expired in-progress quiz attempts (server-side timer
        // enforcement — independent of the frontend countdown).
        $schedule->command('quiz:expire-attempts')->everyFiveMinutes();
        // Rebuild league leaderboards from the XP ledger nightly.
        $schedule->command('quiz:leaderboards')->daily();

        // --- EXAM ATTEMPT HYGIENE ---
        // Auto-submit regular exam attempts whose expires_at has passed, so
        // abandoned attempts do not linger in started/in_progress forever.
        $schedule->command('exams:auto-submit-expired')->everyFiveMinutes();

        // --- LEADERBOARD SNAPSHOTS ---
        // Points/referrals/activity snapshots for the legacy points
        // leaderboard (LeaderboardSnapshot). Was never scheduled before.
        $schedule->job(new \App\Jobs\GenerateLeaderboardSnapshot('daily'))->dailyAt('23:55');
        $schedule->job(new \App\Jobs\GenerateLeaderboardSnapshot('weekly'))->weekly()->sundays()->at('23:55');
        $schedule->job(new \App\Jobs\GenerateLeaderboardSnapshot('monthly'))->monthlyOn(1, '00:05');

        // --- SUBSCRIPTION & PREMIUM ---
        // Run hourly to check and expire subscriptions (dedicated command)
        $schedule->command('subscriptions:expire')->hourly();

        // Auto-renew points-unlocked premium every 4 hours (catches rewards expiring overnight)
        $schedule->command('premium:auto-renew')->everyFourHours();

        // --- STUDY PLAN NOTIFICATIONS ---
        $schedule->command('studyplan:reminders')->everyFifteenMinutes();
        $schedule->command('studyplan:missed-tasks')->hourly();

        // --- TELEGRAM DAILY DEPARTMENT QUIZ (Workflow A) ---
        // Runs every minute; the command itself matches each department's
        // configured send_time and de-duplicates via the daily-post unique
        // constraint.
        $schedule->command('telegram:send-daily-questions')->everyMinute();

        // --- DATABASE BACKUP ---
        // Daily backup at 2:00 AM UTC
        $schedule->command('db:backup --disk=s3')->dailyAt('02:00');

        // --- CLEANUP ---
        // Daily cleanup of expired password reset tokens (Laravel 9)
        $schedule->command('auth:clear-resets')->daily();
                // --- AI KEY MANAGEMENT ---
        // Reset AI API key cooldowns, failure counts, and daily usage counters.
        // Also prunes request logs older than 30 days.
        $schedule->command('ai:reset-keys', ['--force' => true])->dailyAt('00:30');

        // --- STATISTICS SYNC ---
        $schedule->command('sync:statistics')->hourly();

        // --- AFFILIATE MARKETING SCHEDULED TASKS ---
        // Aggregate daily engagement every hour during active hours
        $schedule->job(new \App\Jobs\Affiliate\AggregateDailyEngagement())->hourly();

        // Calculate daily ad revenue (runs at midnight for previous day)
        $schedule->job(new \App\Jobs\Affiliate\CalculateDailyAdRevenue())->dailyAt('01:00');

        // Update wallet balances daily
        $schedule->job(new \App\Jobs\Affiliate\UpdateWalletBalances())->dailyAt('02:00');

        // Fraud detection scan daily
        $schedule->job(new \App\Jobs\Affiliate\DetectFraud())->dailyAt('03:00');

        // Release pending commissions that passed holding period
        $schedule->job(new \App\Jobs\Affiliate\ReleasePendingCommissions())->dailyAt('04:00');

        // Expire old referral cookies beyond cookie lifetime
        $schedule->job(new \App\Jobs\Affiliate\ExpireReferralCookies())->dailyAt('05:00');

        // Generate weekly affiliate reports
        $schedule->job(new \App\Jobs\Affiliate\GenerateAffiliateReports('weekly'))->weekly()->sundays()->at('06:00');

        // Generate monthly affiliate reports
        $schedule->job(new \App\Jobs\Affiliate\GenerateAffiliateReports('monthly'))->monthlyOn(1, '06:00');

        // --- INTELLIGENCE AUTOMATION ---
        // Calculate competitor scores and rankings daily
        $schedule->command('intelligence:automate --action=scores')->dailyAt('03:00');

        // Track social media growth metrics daily
        $schedule->command('intelligence:automate --action=growth --period=monthly')->dailyAt('04:00');

        // Estimate competitor revenue weekly
        $schedule->command('intelligence:automate --action=revenue')->weekly()->sundays()->at('05:00');
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');


        require base_path('routes/console.php');
    }
}
