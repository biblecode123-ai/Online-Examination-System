<?php

namespace App\Console\Commands;

use App\Services\ExamAttempt\ExamAttemptService;
use Illuminate\Console\Command;

/**
 * Auto-submit exam attempts whose server-side timer (expires_at) has passed.
 *
 * Without this, abandoned attempts stay in `started`/`in_progress` forever,
 * polluting student trends, resume lists and per-question skip statistics.
 * The same logic is exposed over HTTP at POST /exam-attempts/auto-submit-expired.
 */
class AutoSubmitExpiredAttempts extends Command
{
    protected $signature = 'exams:auto-submit-expired';

    protected $description = 'Auto-submit exam attempts whose time limit has expired';

    public function handle(ExamAttemptService $attemptService): int
    {
        $count = $attemptService->autoSubmitExpiredAttempts();

        $this->info("{$count} expired attempts auto-submitted");

        return self::SUCCESS;
    }
}
