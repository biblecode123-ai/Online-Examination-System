<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to ALL admin users when a user uploads payment proof.
 */
class PaymentProofSubmittedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected SubscriptionPayment $payment) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        $user = $this->payment->user;
        $plan = $this->payment->plan;

        return (new MailMessage)
            ->subject('💰 New Payment Proof Submitted — Action Required')
            ->greeting('Hello Admin!')
            ->line("**{$user->name}** has uploaded a payment proof for the **{$plan->name}** plan.")
            ->line("**Amount:** {$this->payment->amount} ETB")
            ->action('Review Payment', config('app.admin_url', config('app.url')) . '/admin/payments')
            ->line('Please review and approve or reject this payment.')
            ->salutation('— ' . config('app.name') . ' System');
    }

    public function toArray($notifiable): array
    {
        return [
            'type'       => 'payment_proof_submitted',
            'title'      => 'New Payment Proof Submitted',
            'message'    => "{$this->payment->user->name} uploaded proof for the {$this->payment->plan->name} plan ({$this->payment->amount} ETB).",
            'payment_id' => $this->payment->id,
            'user_id'    => $this->payment->user_id,
            'url'        => '/admin/payments',
        ];
    }
}
