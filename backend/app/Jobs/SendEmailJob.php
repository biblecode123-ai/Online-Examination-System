<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * SendEmailJob - Queueable job for sending emails asynchronously
 *
 * This job processes email sending in the background to prevent
 * blocking API responses. Configure queue connection in config/queue.php
 *
 * Usage:
 *   SendEmailJob::dispatch($user, new WelcomeMail($user))->onQueue('emails');
 */
class SendEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying
     */
    public int $backoff = 60;

    /**
     * The maximum seconds the job should run
     */
    public int $timeout = 120;

    /**
     * Recipient email address
     */
    protected string $to;

    /**
     * Email subject
     */
    protected string $subject;

    /**
     * Email body/content (can be view name or HTML string)
     */
    protected $content;

    /**
     * Additional email data
     */
    protected array $data;

    /**
     * Whether content is a view
     */
    protected bool $isView;

    /**
     * Create a new job instance
     *
     * @param  string  $to Recipient email
     * @param  string  $subject Email subject
     * @param  string|array  $content View name or HTML string, or ['view' => 'name', 'data' => [...]]
     * @param  array  $data Additional data for the email
     */
    public function __construct(string $to, string $subject, $content, array $data = [])
    {
        $this->to = $to;
        $this->subject = $subject;
        $this->data = $data;

        // Handle both simple string and structured content
        if (is_array($content)) {
            $this->isView = isset($content['view']);
            if ($this->isView) {
                $this->content = $content['view'];
                $this->data = array_merge($this->data, $content['data'] ?? []);
            } else {
                $this->content = $content['html'] ?? $content['body'] ?? '';
                $this->isView = false;
            }
        } else {
            $this->content = $content;
            $this->isView = false;
        }
    }

    /**
     * Execute the job
     */
    public function handle(): void
    {
        try {
            Log::info('Sending email job started', [
                'to' => $this->to,
                'subject' => $this->subject,
                'is_view' => $this->isView,
            ]);

            if ($this->isView) {
                // Send using Blade view
                Mail::send(
                    $this->content,
                    $this->data,
                    function ($message) {
                        $message->to($this->to)
                            ->subject($this->subject);
                    }
                );
            } else {
                // Send raw HTML email
                Mail::html(
                    $this->content,
                    function ($message) {
                        $message->to($this->to)
                            ->subject($this->subject);
                    }
                );
            }

            Log::info('Email sent successfully', [
                'to' => $this->to,
                'subject' => $this->subject,
            ]);
        } catch (\Exception $e) {
            Log::error('Email sending failed', [
                'to' => $this->to,
                'subject' => $this->subject,
                'error' => $e->getMessage(),
            ]);

            // Re-throw to trigger retry mechanism
            throw $e;
        }
    }

    /**
     * Handle a job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('SendEmailJob failed permanently', [
            'to' => $this->to,
            'subject' => $this->subject,
            'error' => $exception->getMessage(),
        ]);

        // Could notify admin or store failed email for later retry
    }

    /**
     * Get the tags that should be assigned to the job
     * Note: Don't include email in tags to avoid PII exposure in logs
     */
    public function tags(): array
    {
        return [
            'email',
            'subject:'.substr(md5($this->subject), 0, 8),
        ];
    }
}
