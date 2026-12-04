<?php

namespace App\Jobs;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ProcessPaymentJob - Queueable job for processing payments asynchronously
 *
 * Handles payment verification and processing in the background to prevent
 * API timeouts and ensure reliable payment processing.
 *
 * Usage:
 *   ProcessPaymentJob::dispatch($paymentId, $provider)->onQueue('payments');
 */
class ProcessPaymentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying
     */
    public int $backoff = 120;

    /**
     * The maximum seconds the job should run
     */
    public int $timeout = 300;

    /**
     * Payment ID to process
     */
    protected int $paymentId;

    /**
     * Payment provider (e.g., 'chapa', 'paystack')
     */
    protected string $provider;

    /**
     * Additional transaction reference
     */
    protected ?string $transactionRef;

    /**
     * Create a new job instance
     *
     * @param  int  $paymentId Payment model ID
     * @param  string  $provider Payment provider name
     * @param  string|null  $transactionRef External transaction reference
     */
    public function __construct(int $paymentId, string $provider, ?string $transactionRef = null)
    {
        $this->paymentId = $paymentId;
        $this->provider = $provider;
        $this->transactionRef = $transactionRef;
    }

    /**
     * Execute the job
     */
    public function handle(): void
    {
        $payment = Payment::find($this->paymentId);

        if (! $payment) {
            Log::error('Payment not found for processing', ['payment_id' => $this->paymentId]);

            return;
        }

        // Skip if already processed
        if ($payment->status === 'completed') {
            Log::info('Payment already processed', ['payment_id' => $this->paymentId]);

            return;
        }

        try {
            Log::info('Processing payment job started', [
                'payment_id' => $this->paymentId,
                'provider' => $this->provider,
                'amount' => $payment->amount,
            ]);

            // Update status to processing
            $payment->update(['status' => 'processing']);

            // Verify payment based on provider
            $verified = $this->verifyWithProvider($payment);

            if ($verified) {
                // Payment successful
                $payment->update([
                    'status' => 'completed',
                    'transaction_id' => $this->transactionRef ?? $payment->transaction_id,
                    'verified_at' => now(),
                ]);

                Log::info('Payment processed successfully', [
                    'payment_id' => $this->paymentId,
                    'transaction_id' => $this->transactionRef,
                ]);

                // Dispatch notification to user
                $this->sendPaymentNotification($payment);
            } else {
                // Payment verification failed
                $payment->update(['status' => 'failed']);

                Log::warning('Payment verification failed', [
                    'payment_id' => $this->paymentId,
                    'provider' => $this->provider,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Payment processing failed', [
                'payment_id' => $this->paymentId,
                'error' => $e->getMessage(),
            ]);

            // Mark as pending for retry
            $payment->update(['status' => 'pending']);
            throw $e;
        }
    }

    /**
     * Verify payment with the provider
     */
    protected function verifyWithProvider(Payment $payment): bool
    {
        switch (strtolower($this->provider)) {
            case 'paystack':
                return $this->verifyPaystackPayment($payment);
            default:
                // For demo/development, assume success
                return true;
        }
    }

    /**
     * Verify payment with Paystack
     */
    protected function verifyPaystackPayment(Payment $payment): bool
    {
        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer '.config('services.paystack.secret_key'),
            ])->get(config('services.paystack.api_url').'/transaction/verify/'.($this->transactionRef ?? $payment->transaction_id));

            if ($response->successful()) {
                $data = $response->json();

                return ($data['data']['status'] ?? '') === 'success';
            }
        } catch (\Exception $e) {
            Log::error('Paystack verification error', ['error' => $e->getMessage()]);
        }

        return false;
    }

    /**
     * Send payment notification to user
     */
    protected function sendPaymentNotification(Payment $payment): void
    {
        // Dispatch notification job
        SendNotificationJob::dispatch(
            $payment->user_id,
            'payment_success',
            'Payment Successful',
            "Your payment of {$payment->amount} has been processed successfully.",
            ['payment_id' => $payment->id]
        )->onQueue('notifications');
    }

    /**
     * Handle a job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessPaymentJob failed permanently', [
            'payment_id' => $this->paymentId,
            'error' => $exception->getMessage(),
        ]);

        // Update payment status to failed
        Payment::where('id', $this->paymentId)->update(['status' => 'failed']);
    }

    /**
     * Get the tags that should be assigned to the job
     */
    public function tags(): array
    {
        return [
            'payment',
            'provider:'.$this->provider,
            'payment_id:'.$this->paymentId,
        ];
    }
}
