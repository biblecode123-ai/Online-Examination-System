<?php

namespace App\Notifications;

use App\Models\SubscriptionPayment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminPaymentSubmittedNotification extends Notification
{
    use Queueable;

    protected SubscriptionPayment $payment;
    protected $student;

    public function __construct(SubscriptionPayment $payment)
    {
        $this->payment = $payment;
        $this->student = $payment->user;
    }

    public function via($notifiable)
    {
        // Store in DB so all admin users get a bell icon.
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        return [
            'title' => "📥 New Payment Submitted",
            'message' => "Student {$this->student->name} ({$this->student->email}) submitted a payment of {$this->payment->amount} ETB for the {$this->payment->plan_name} plan.",
            'payment_id' => $this->payment->id,
            'student_id' => $this->student->id,
            'plan_name'  => $this->payment->plan_name,
            'amount'     => $this->payment->amount,
            'url'        => "/admin/payments/{$this->payment->id}",
        ];
    }

    public function toMail($notifiable)
    {
        // Not used in current flow but kept for future email notifications.
        return (new MailMessage)
            ->subject('New Payment Submitted')
            ->line("Student {$this->student->name} ({$this->student->email}) submitted a payment.")
            ->line('Amount: ' . $this->payment->amount . ' ETB')
            ->line('Plan: ' . $this->payment->plan_name)
            ->action('View in Admin Panel', url('/admin/payments/' . $this->payment->id))
            ->line('Thank you.');
    }
}
