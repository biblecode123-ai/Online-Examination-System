<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],

        // ==============================================================
        // AFFILIATE MARKETING & REFERRAL SYSTEM EVENTS
        // ==============================================================
        \App\Events\Affiliate\ReferralClicked::class => [
            \App\Listeners\Affiliate\HandleReferralClicked::class,
        ],
        \App\Events\Affiliate\VisitorCreated::class => [
            \App\Listeners\Affiliate\HandleVisitorCreated::class,
        ],
        \App\Events\Affiliate\UserAttributed::class => [
            \App\Listeners\Affiliate\HandleUserAttributed::class,
        ],
        \App\Events\Affiliate\EngagementUpdated::class => [
            \App\Listeners\Affiliate\HandleEngagementUpdated::class,
        ],
        \App\Events\Affiliate\AdRevenueCalculated::class => [
            \App\Listeners\Affiliate\HandleAdRevenueCalculated::class,
        ],
        \App\Events\Affiliate\PremiumCommissionCreated::class => [
            \App\Listeners\Affiliate\HandlePremiumCommissionCreated::class,
        ],
        \App\Events\Affiliate\CommissionCreated::class => [
            \App\Listeners\Affiliate\HandleCommissionCreated::class,
        ],
        \App\Events\Affiliate\WalletUpdated::class => [
            \App\Listeners\Affiliate\HandleWalletUpdated::class,
        ],
        \App\Events\Affiliate\WithdrawalRequested::class => [
            \App\Listeners\Affiliate\HandleWithdrawalRequested::class,
        ],
        \App\Events\Affiliate\WithdrawalApproved::class => [
            \App\Listeners\Affiliate\HandleWithdrawalApproved::class,
        ],
        \App\Events\Affiliate\FraudDetected::class => [
            \App\Listeners\Affiliate\HandleFraudDetected::class,
        ],

        // ==============================================================
        // EXAM STATISTICS EVENTS
        // ==============================================================
        \App\Events\ExamSubmitted::class => [
            \App\Listeners\UpdateQuestionStatistics::class,
        ],

        // ==============================================================
        // TELEGRAM - NEW QUESTION NOTIFICATIONS (Workflow B)
        // ==============================================================
        \App\Events\QuestionPublished::class => [
            \App\Listeners\NotifyStudentsOfNewQuestion::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }

    /**
     * Determine if events and listeners should be automatically discovered.
     *
     * @return bool
     */
    public function shouldDiscoverEvents()
    {
        return false;
    }
}
