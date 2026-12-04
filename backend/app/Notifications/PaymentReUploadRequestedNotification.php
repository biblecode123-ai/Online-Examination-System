<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReUploadRequestedNotification extends Notification implements ShouldQueue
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
        $reason = $this->payment->admin_note ?? 'The uploaded receipt needs to be clearer';

        return (new MailMessage)
            ->subject('📎 Please Re-upload Payment Receipt')
            ->greeting("Hello {$user->name}!")
            ->line("We need a clearer payment receipt for your **{$plan->name}** plan payment.")
            ->line("**Reason:** {$reason}")
            ->line('Please upload a clearer image or screenshot of your payment receipt.')
            ->action('Re-upload Receipt', config('app.url') . '/premium/payments')
            ->salutation('— ' . config('app.name'));
    }

    public function toArray($notifiable): array
    {
        $plan = $this->payment->plan;

        return [
            'type' => 'payment_re_upload_requested',
            'title' => 'Re-upload Payment Receipt',
            'message' => "Please re-upload a clearer receipt for your {$plan->name} plan payment. Reason: {$this->payment->admin_note}",
            'payment_id' => $this->payment->id,
            'plan_id' => $this->payment->plan_id,
            'reason' => $this->payment->admin_note,
            'url' => '/premium/payments',
        ];
    }
}
