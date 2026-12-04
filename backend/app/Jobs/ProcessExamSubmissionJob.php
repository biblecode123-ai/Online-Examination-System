<?php

namespace App\Jobs;

use App\Models\ExamAttempt;
use App\Services\ExamSubmissionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * ProcessExamSubmissionJob - Queueable job for processing exam submissions
 *
 * Handles grading and score calculation in the background to prevent
 * API timeouts for large exams with many questions.
 *
 * Usage:
 *   ProcessExamSubmissionJob::dispatch($attemptId)->onQueue('high');
 */
class ProcessExamSubmissionJob implements ShouldQueue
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
    public int $timeout = 600;

    /**
     * Exam attempt ID to process
     */
    protected int $attemptId;

    /**
     * Create a new job instance
     *
     * @param  int  $attemptId ExamAttempt model ID
     */
    public function __construct(int $attemptId)
    {
        $this->attemptId = $attemptId;
    }

    /**
     * Execute the job
     */
    public function handle(ExamSubmissionService $submissionService): void
    {
        $attempt = ExamAttempt::with(['exam', 'user', 'answers'])->find($this->attemptId);

        if (! $attempt) {
            Log::error('Exam attempt not found', ['attempt_id' => $this->attemptId]);

            return;
        }

        // Skip if already processed
        if ($attempt->status === 'completed') {
            Log::info('Exam submission already processed', ['attempt_id' => $this->attemptId]);

            return;
        }

        try {
            Log::info('Processing exam submission job started', [
                'attempt_id' => $this->attemptId,
                'exam_id' => $attempt->exam_id,
                'user_id' => $attempt->user_id,
            ]);

            // Update status to processing
            $attempt->update(['status' => 'processing']);

            // Process the submission using the service
            $result = $submissionService->processSubmission($attempt);

            // Update attempt with results
            $attempt->update([
                'status' => 'completed',
                'score' => $result['score'],
                'percentage' => $result['percentage'],
                'passed' => $result['passed'],
                'completed_at' => now(),
                'time_taken' => $result['time_taken'],
            ]);

            Log::info('Exam submission processed successfully', [
                'attempt_id' => $this->attemptId,
                'score' => $result['score'],
                'percentage' => $result['percentage'],
            ]);

            // Send notification to user
            $this->sendResultNotification($attempt, $result);
        } catch (\Exception $e) {
            Log::error('Exam submission processing failed', [
                'attempt_id' => $this->attemptId,
                'error' => $e->getMessage(),
            ]);

            // Mark as pending for retry
            $attempt->update(['status' => 'pending']);
            throw $e;
        }
    }

    /**
     * Send exam result notification to user
     */
    protected function sendResultNotification(ExamAttempt $attempt, array $result): void
    {
        $message = $result['passed']
            ? "Congratulations! You passed the exam with {$result['percentage']}%"
            : "You scored {$result['percentage']}% in the exam. Keep practicing!";

        SendNotificationJob::dispatch(
            $attempt->user_id,
            'exam_completed',
            'Exam Results Available',
            $message,
            [
                'attempt_id' => $attempt->id,
                'exam_id' => $attempt->exam_id,
                'score' => $result['score'],
                'percentage' => $result['percentage'],
                'passed' => $result['passed'],
            ]
        )->onQueue('notifications');
    }

    /**
     * Handle a job failure
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('ProcessExamSubmissionJob failed permanently', [
            'attempt_id' => $this->attemptId,
            'error' => $exception->getMessage(),
        ]);

        // Update attempt status to failed
        ExamAttempt::where('id', $this->attemptId)->update(['status' => 'failed']);
    }

    /**
     * Get the tags that should be assigned to the job
     */
    public function tags(): array
    {
        return [
            'exam',
            'submission',
            'attempt_id:'.$this->attemptId,
        ];
    }
}
