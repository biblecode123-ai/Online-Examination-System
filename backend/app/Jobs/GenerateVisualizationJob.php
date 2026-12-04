<?php

namespace App\Jobs;

use App\Models\Question;
use App\Models\QuestionVisualization;
use App\Services\AIImport\VisualizationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateVisualizationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 180;
    public int $backoff = 30;

    public function __construct(
        public int $questionId
    ) {}

    public function handle(): void
    {
        $question = Question::with(['options', 'topic', 'chapter', 'course'])->find($this->questionId);

        if (!$question) {
            Log::warning("GenerateVisualizationJob: Question {$this->questionId} not found");
            return;
        }

        $existing = $question->questionVisualization;

        if ($existing && $existing->isCompleted()) {
            return;
        }

        if ($existing && $existing->isProcessing()) {
            return;
        }

        if (!$existing) {
            QuestionVisualization::create([
                'question_id' => $question->id,
                'status' => 'processing',
                'generation_version' => 1,
            ]);
        }

        $service = new VisualizationService();
        $service->generateForQuestion($question);
    }

    public function failed(\Throwable $exception): void
    {
        Log::error("GenerateVisualizationJob failed for question {$this->questionId}: " . $exception->getMessage());

        $visualization = QuestionVisualization::where('question_id', $this->questionId)
            ->where('status', 'processing')
            ->first();

        if ($visualization) {
            $visualization->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
            ]);
        }
    }
}
