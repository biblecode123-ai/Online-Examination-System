<?php

namespace App\Services;

use App\Models\Question;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class AIAutoFillService
{
    protected string $apiKey;
    protected string $model;
    protected string $baseUrl = 'https://api.openai.com/v1/chat/completions';

    public function __construct()
    {
        $this->apiKey = env('OPENAI_API_KEY') ?? config('services.openai.key') ?? '';
        $this->model = env('OPENAI_MODEL', 'gpt-4.1-mini');
    }

    /**
     * Get an explanation for a question. Returns the existing one if available,
     * otherwise generates via AI, saves it permanently, then returns it.
     */
    public function getOrGenerateExplanation(Question $question, string $selectedAnswer): array
    {
        // Defense-in-depth (security audit C-2): every caller of this method
        // exposes the correct answer. Throw if the student making the call has
        // an active test/real-exam attempt on any exam containing this
        // question. The study-mode answer flow never triggers this because
        // study attempts are not test/real_exam mode.
        if (function_exists('auth') && auth()->check()
            && auth()->user() && method_exists($question, 'exams')) {
            $blocked = \App\Models\ExamAttempt::query()
                ->where('user_id', auth()->id())
                ->whereIn('mode', ['test', 'real_exam', 'real_state'])
                ->whereIn('status', ['started', 'in_progress'])
                ->where(function ($q) {
                    $q->whereNull('end_time')->orWhere('end_time', '>', now());
                })
                ->whereHas('exam.questions', function ($q) use ($question) {
                    $q->where('questions.id', $question->id);
                })
                ->exists();
            if ($blocked) {
                throw new \Illuminate\Auth\Access\AuthorizationException(
                    'Answer key locked during active exam attempt.'
                );
            }
        }

        // 1. Return existing explanation immediately
        if ($question->explanation && trim($question->explanation) !== '') {
            return [
                'question_id' => $question->id,
                'correct_answer' => $this->getCorrectAnswer($question),
                'explanation' => $question->explanation,
                'source' => 'database',
            ];
        }

        // 2. Prevent duplicate AI calls with a simple lock
        $lockKey = "explanation:{$question->id}";
        if (Cache::has($lockKey)) {
            return [
                'question_id' => $question->id,
                'correct_answer' => $this->getCorrectAnswer($question),
                'explanation' => 'Explanation is being generated. Please try again shortly.',
                'source' => 'pending',
            ];
        }

        Cache::put($lockKey, true, 30);

        try {
            // 3. Generate via AI
            $explanation = $this->generateWithAI($question, $selectedAnswer);

            if ($explanation) {
                // 4. Save permanently to questions.explanation
                $question->update(['explanation' => $explanation]);

                Cache::forget($lockKey);

                return [
                    'question_id' => $question->id,
                    'correct_answer' => $this->getCorrectAnswer($question),
                    'explanation' => $explanation,
                    'source' => 'ai_generated',
                ];
            }

            Cache::forget($lockKey);

            return [
                'question_id' => $question->id,
                'correct_answer' => $this->getCorrectAnswer($question),
                'explanation' => 'Explanation is currently unavailable. Please try again later.',
                'source' => 'fallback',
            ];
        } catch (\Exception $e) {
            Cache::forget($lockKey);
            Log::error('AIAutoFillService error: ' . $e->getMessage());

            return [
                'question_id' => $question->id,
                'correct_answer' => $this->getCorrectAnswer($question),
                'explanation' => 'Explanation is currently unavailable. Please try again later.',
                'source' => 'fallback',
            ];
        }
    }

    protected function getCorrectAnswer(Question $question): string
    {
        if ($question->relationLoaded('options') && $question->options->isNotEmpty()) {
            $correct = $question->options->where('is_correct', true)->first();
            if ($correct) {
                return $correct->option_label ? "{$correct->option_label} - {$correct->option_text}" : $correct->option_text;
            }
        }
        return $question->answer ?? 'Not specified';
    }

    protected function generateWithAI(Question $question, string $selectedAnswer): ?string
    {
        if (empty($this->apiKey)) {
            Log::error('OpenAI API key is missing in AIAutoFillService.');
            return null;
        }

        if (!$question->relationLoaded('options')) {
            $question->load('options');
        }

        $questionText = $question->question_text;
        $correctAnswer = $this->getCorrectAnswer($question);

        $optionsText = '';
        if ($question->options->isNotEmpty()) {
            foreach ($question->options as $option) {
                $label = $option->option_label ?? '';
                $optionsText .= "- Option " . ($label ? "{$label}: " : "") . $option->option_text . "\n";
            }
        }

        $prompt = "You are an expert tutor. Explain the question in a simple and clear way.\n\n"
            . "Question: {$questionText}\n"
            . ($optionsText ? "Options:\n{$optionsText}\n" : "")
            . "Correct Answer: {$correctAnswer}\n"
            . "Selected Answer: {$selectedAnswer}\n\n"
            . "Include:\n"
            . "- Why the correct answer is correct\n"
            . "- Why the selected answer is correct or incorrect\n"
            . "- Brief explanation of other options\n"
            . "- Keep it simple and educational";

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl, [
                    'model' => $this->model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are a professional educational tutor designed to help students learn effectively.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 1024,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['choices'][0]['message']['content'] ?? null;
            }

            Log::error('AIAutoFillService API error: ' . $response->body());
            return null;
        } catch (\Exception $e) {
            Log::error('AIAutoFillService Exception: ' . $e->getMessage());
            return null;
        }
    }
}
