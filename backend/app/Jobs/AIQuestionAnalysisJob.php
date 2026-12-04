<?php

namespace App\Jobs;

use App\Models\Question;
use App\Models\AIContentSuggestion;
use App\Services\AI\AIQuestionAnalyzer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AIQuestionAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 600;

    protected array $questionIds;

    public function __construct(array $questionIds)
    {
        $this->questionIds = $questionIds;
    }

    public function handle(AIQuestionAnalyzer $analyzer): void
    {
        $questions = Question::with(['options', 'topic.chapter.course', 'subTopic'])
            ->whereIn('id', $this->questionIds)
            ->get();

        foreach ($questions as $question) {
            try {
                $analysis = $analyzer->analyzeContentGaps($question);
                $missingFields = $analysis['missing_fields'];

                if (empty($missingFields)) {
                    continue;
                }

                $suggestions = $analyzer->generateSuggestions($question, $missingFields);

                if (empty($suggestions) || isset($suggestions['error'])) {
                    Log::warning('AI analysis failed for question', [
                        'question_id' => $question->id,
                        'error' => $suggestions['error'] ?? 'empty response',
                    ]);
                    continue;
                }

                DB::beginTransaction();
                try {
                    foreach ($missingFields as $type) {
                        $suggestedValue = match ($type) {
                            'correct_answer' => $suggestions['correct_answer'] ?? null,
                            'explanation' => $suggestions['explanation'] ?? null,
                            'topic' => $suggestions['suggested_topic'] ?? null,
                            'subtopic' => $suggestions['suggested_subtopic'] ?? null,
                            'difficulty' => ['value' => $suggestions['difficulty'] ?? null],
                            'bloom_level' => ['value' => $suggestions['bloom_level'] ?? null],
                            default => null,
                        };

                        if ($suggestedValue === null) {
                            continue;
                        }

                        AIContentSuggestion::create([
                            'question_id' => $question->id,
                            'type' => $type,
                            'old_value' => null,
                            'suggested_value' => $suggestedValue,
                            'confidence_score' => $suggestions['confidence_score'] ?? 0.5,
                            'status' => 'pending',
                            'generated_by' => 'ai',
                        ]);
                    }

                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error('Failed to store AI suggestion in job', [
                        'question_id' => $question->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            } catch (\Exception $e) {
                Log::error('AI question analysis job failed', [
                    'question_id' => $question->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('AIQuestionAnalysisJob failed completely', [
            'question_ids' => $this->questionIds,
            'error' => $e->getMessage(),
        ]);
    }
}
