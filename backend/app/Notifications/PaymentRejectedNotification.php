<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentRejectedNotification extends Notification implements ShouldQueue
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
        $reason = $this->payment->admin_note ?? 'No reason provided';

        return (new MailMessage)
            ->subject('❌ Payment Not Verified')
            ->greeting("Hello {$user->name}!")
            ->line("Your payment for the **{$plan->name}** plan could not be verified.")
            ->line("**Reason:** {$reason}")
            ->line('You can submit a new payment request with correct details.')
            ->action('Submit New Payment', config('app.url') . '/premium')
            ->salutation('— ' . config('app.name'));
    }

    public function toArray($notifiable): array
    {
        $plan = $this->payment->plan;

        return [
            'type' => 'payment_rejected',
            'title' => 'Payment Rejected',
            'message' => "Your payment for the {$plan->name} plan was not verified. Reason: {$this->payment->admin_note}",
            'payment_id' => $this->payment->id,
            'plan_id' => $this->payment->plan_id,
            'reason' => $this->payment->admin_note,
            'url' => '/premium',
        ];
    }
}
