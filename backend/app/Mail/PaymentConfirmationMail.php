<?php

namespace App\Mail;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * PaymentConfirmationMail - Mailable for payment confirmation emails
 *
 * Example usage:
 *   Mail::to($user)->send(new PaymentConfirmationMail($payment));
 *
 * Or queue it:
 *   PaymentConfirmationMail::dispatch($payment)->onQueue('emails');
 */
class PaymentConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Payment instance
     */
    protected Payment $payment;

    /**
     * Create a new message instance
     *
     * @param  Payment  $payment Payment to send confirmation for
     */
    public function __construct(Payment $payment)
    {
        $this->payment = $payment->load('user');
    }

    /**
     * Get the message envelope
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment Confirmed - Thank You!',
        );
    }

    /**
     * Get the message content definition
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.payment-confirmation',
            with: [
                'payment' => $this->payment,
                'user' => $this->payment->user,
                'amount' => number_format($this->payment->amount, 2),
                'currency' => $this->payment->currency ?? 'ETB',
                'transactionId' => $this->payment->transaction_id,
            ],
        );
    }

    /**
     * Get the attachments for the message
     */
    public function attachments(): array
    {
        return [];
    }
}
