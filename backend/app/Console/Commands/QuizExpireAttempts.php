<?php

namespace App\Console\Commands;

use App\Models\ExamAttempt;
use App\Services\Quiz\QuizService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Server-side expiration enforcement for Quiz attempts.
 *
 * The attempt duration (Exam.total_time) is enforced independently of the
 * frontend: any started attempt whose window has elapsed is finalized through
 * the same authoritative pipeline as a manual submit. This covers browser
 * closes, disconnects, clock tampering and students who never return.
 */
class QuizExpireAttempts extends Command
{
    protected $signature = 'quiz:expire-attempts';

    protected $description = 'Auto-finalize expired in-progress Quiz attempts (server-side timer enforcement).';

    public function handle(QuizService $quiz): int
    {
        $attempts = ExamAttempt::whereIn('status', ['started', 'in_progress'])
            ->with('exam.category')
            ->get()
            ->filter(fn ($attempt) => $attempt->exam && $attempt->exam->isQuiz() && $attempt->hasTimeExpired());

        $count = 0;

        foreach ($attempts as $attempt) {
            try {
                $quiz->finalize($attempt, [], auto: true);
                $count++;
            } catch (\Throwable $e) {
                Log::error("Quiz auto-finalize failed for attempt {$attempt->id}: ".$e->getMessage());
            }
        }

        $this->info("Auto-finalized {$count} expired quiz attempt(s).");

        return self::SUCCESS;
    }
}
