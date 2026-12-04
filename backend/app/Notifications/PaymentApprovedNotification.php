<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected SubscriptionPayment $payment) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        $plan = $this->payment->plan;
        $user = $this->payment->user;

        return (new MailMessage)
            ->subject('🎉 Payment Approved — Premium Activated!')
            ->greeting("Hello {$user->name}!")
            ->line("Your payment for the **{$plan->name}** plan has been verified and approved.")
            ->line("**Amount:** {$this->payment->amount} ETB")
            ->line("**Premium Active Until:** " . $this->payment->approved_at?->addDays($plan->duration_days)->format('M d, Y'))
            ->line('All premium features are now unlocked. Enjoy your premium experience!')
            ->action('Go to Dashboard', config('app.url'))
            ->salutation('— ' . config('app.name'));
    }

    public function toArray($notifiable): array
    {
        $plan = $this->payment->plan;

        return [
            'type' => 'payment_approved',
            'title' => 'Payment Approved',
            'message' => "Your payment for the {$plan->name} plan ({$this->payment->amount} ETB) has been approved. Premium is now active!",
            'payment_id' => $this->payment->id,
            'plan_id' => $this->payment->plan_id,
            'amount' => $this->payment->amount,
            'url' => '/dashboard',
        ];
    }
}
