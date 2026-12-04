<?php

namespace App\Jobs;

use App\Models\UserActivityLog;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * SendNotificationJob - Queueable job for sending notifications asynchronously
 *
 * Handles various notification types including:
 * - In-app notifications (activity logs)
 * - Push notifications (future implementation)
 * - SMS notifications (future implementation)
 *
 * Usage:
 *   SendNotificationJob::dispatch($userId, 'exam_reminder', 'Exam Tomorrow', 'Your exam starts tomorrow')->onQueue('notifications');
 */
class SendNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying
     */
    public int $backoff = 30;

    /**
     * The maximum seconds the job should run
     */
    public int $timeout = 60;

    /**
     * User ID to send notification to
     */
    protected int $userId;

    /**
     * Notification type/category
     */
    protected string $type;

    /**
     * Notification title
     */
    protected string $title;

    /**
     * Notification message
     */
    protected string $message;

    /**
     * Additional notification data
     */
    protected array $data;

    /**
     * Create a new job instance
     *
     * @param  int  $userId User ID
     * @param  string  $type Notification type (e.g., 'payment_success', 'exam_reminder')
     * @param  string  $title Notification title
     * @param  string  $message Notification message
     * @param  array  $data Additional data
     */
    public function __construct(
        int $userId,
        string $type,
        string $title,
        string $message,
        array $data = []
    ) {
        $this->userId = $userId;
        $this->type = $type;
        $this->title = $title;
        $this->message = $message;
        $this->data = $data;
    }

    /**
     * Execute the job
     */
    public function handle(): void
    {
        $user = User::find($this->userId);

        if (! $user) {
            Log::warning('Notification user not found', ['user_id' => $this->userId]);

            return;
        }

        try {
            Log::info('Processing notification job', [
                'user_id' => $this->userId,
                'type' => $this->type,
                'title' => $this->title,
            ]);

            // 1. Create in-app notification (activity log)
            $this->createInAppNotification($user);

            // 2. Send push notification (if user has device token)
            if (! empty($user->device_token)) {
                $this->sendPushNotification($user);
            }

            // 3. Send SMS if phone is available and type requires it
            if (! empty($user->phone) && $this->shouldSendSms()) {
                $this->sendSmsNotification($user);
            }

            Log::info('Notification sent successfully', [
                'user_id' => $this->userId,
                'type' => $this->type,
            ]);
        } catch (\Exception $e) {
            Log::error('Notification job failed', [
                'user_id' => $this->userId,
                'type' => $this->type,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Create in-app notification using UserActivityLog
     */
    protected function createInAppNotification(User $user): void
    {
        // Map notification type to activity log action
        $action = $this->mapTypeToAction($this->type);

        UserActivityLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'description' => $this->message,
            'metadata' => json_encode(array_merge($this->data, [
                'title' => $this->title,
                'type' => $this->type,
            ])),
        ]);
    }

    /**
     * Map notification type to activity log action
     */
    protected function mapTypeToAction(string $type): string
    {
        $typeMap = [
            'payment_success' => 'payment_completed',
            'payment_failed' => 'payment_failed',
            'exam_available' => 'exam_available',
            'exam_reminder' => 'exam_reminder',
            'exam_completed' => 'exam_completed',
            'scholarship_new' => 'scholarship_available',
            'scholarship_reminder' => 'scholarship_reminder',
            'achievement' => 'achievement_unlocked',
            'leaderboard_update' => 'leaderboard_updated',
            'general' => 'notification',
        ];

        return $typeMap[$type] ?? 'notification';
    }

    /**
     * Send push notification (placeholder for Firebase/OneSignal)
     */
    protected function sendPushNotification(User $user): void
    {
        // This is a placeholder - implement with Firebase/OneSignal
        // Example with Firebase:
        //
        // $fcmToken = $user->device_token;
        // $data = [
        //     'notification' => [
        //         'title' => $this->title,
        //         'body' => $this->message,
        //     ],
        //     'data' => $this->data,
        // ];
        //
        // app('firebase.messaging')->sendToDevice($fcmToken, $data);

        Log::debug('Push notification would be sent', [
            'user_id' => $this->userId,
            'token_exists' => ! empty($user->device_token),
        ]);
    }

    /**
     * Determine if SMS should be sent for this notification type
     */
    protected function shouldSendSms(): bool
    {
        // Only send SMS for critical notifications
        $smsTypes = [
            'payment_success',
            'payment_failed',
            'exam_reminder',
        ];

        return in_array($this->type, $smsTypes);
    }

    /**
     * Send SMS notification (placeholder for Twilio/AfricasTalking)
     */
    protected function sendSmsNotification(User $user): void
    {
        // This is a placeholder - implement with Twilio/AfricasTalking
        // Example:
        //
        // $sms = new AfricasTalking($username, $apiKey);
        // $sms->send([
        //     'to' => $user->phone,
        //     'message' => $this->title . ': ' . $this->message,
        // ]);

        Log::debug('SMS notification would be sent', [
            'user_id' => $this->userId,
            'phone' => $user->phone,
        ]);
    }

    /**
     * Handle a job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('SendNotificationJob failed permanently', [
            'user_id' => $this->userId,
            'type' => $this->type,
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Get the tags that should be assigned to the job
     */
    public function tags(): array
    {
        return [
            'notification',
            'type:'.$this->type,
            'user_id:'.$this->userId,
        ];
    }
}
