<?php

namespace App\Services;

use App\Models\Question;
use App\Models\QuestionOption;
use App\Services\AIImport\AIProviderManager;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class QuestionImprovementService
{
    private AIProviderManager $aiManager;
    private ?int $userId = null;

    public function __construct()
    {
        $this->aiManager = new AIProviderManager();
    }

    /**
     * Set the authenticated user ID for request logging.
     */
    public function setUserContext(?int $userId): self
    {
        $this->userId = $userId;
        $this->aiManager->setUserId($userId);
        return $this;
    }

    public function improveQuestion(int $questionId): array
    {
        $this->aiManager->setFeature('question.improve');
        
        // Fail fast if no AI provider is configured
        if (!$this->aiManager->isConfigured()) {
            Log::error('QuestionImprovementService: AI provider is not configured.');
            return [
                'success' => false,
                'message' => 'AI service is not configured. Add a key in Admin > Settings > AI.',
            ];
        }

        $question = Question::with('options')->findOrFail($questionId);

        if ($question->question_type !== 'mcq') {
            return [
                'success' => false,
                'message' => 'Only MCQ questions can be improved.',
            ];
        }

        $currentOptions = [];
        foreach ($question->options as $opt) {
            $label = $opt->option_label ?? $opt->id;
            $currentOptions[$label] = $opt->option_text;
        }

        $correctLabel = '';
        $correctText = '';
        foreach ($question->options as $opt) {
            if ($opt->is_correct) {
                $correctLabel = $opt->option_label ?? '';
                $correctText = $opt->option_text;
                break;
            }
        }

        $subject = $question->topic?->topic_name ?? $question->topic?->name ?? '';
        $topic = '';

        $input = [
            'question' => $question->question_text,
            'options' => $currentOptions,
            'correctAnswer' => $correctLabel ? "{$correctLabel}: {$correctText}" : $correctText,
            'subject' => $subject,
            'topic' => $topic,
        ];

        $systemPrompt = <<<'PROMPT'
You are an expert exam question editor and professional educator AI for a study platform.

Your job is to improve an existing multiple-choice question (MCQ) by fixing answer options and generating a high-quality explanation.

### YOUR TASK

You must perform TWO tasks:

#### 1. FIX ANSWER OPTIONS
- Generate or repair exactly 4 options: A, B, C, D
- Replace any dummy, weak, or meaningless options
- Ensure all options are meaningful and exam-quality
- Ensure ONLY ONE correct answer exists
- Keep options logically related to the question
- Maintain academic accuracy

IMPORTANT:
- DO NOT change the meaning of the question
- DO NOT introduce unrelated concepts
- DO NOT make more than one correct answer

#### 2. GENERATE EXPLANATION
Create a clear educational explanation that includes:
- Why the correct answer is correct
- Briefly explain why each wrong option is incorrect
- Explain the main idea or concept being tested
- Provide a simple memory tip or takeaway

### STRICT RULES
- DO NOT change the question text
- DO NOT change the correct answer unless it is invalid or missing
- DO NOT return extra text outside JSON
- DO NOT hallucinate unrelated facts
- DO NOT include formatting like markdown or HTML

### OUTPUT FORMAT (ONLY JSON)
Return ONLY valid JSON:
{"options":{"A":"string","B":"string","C":"string","D":"string"},"correctAnswer":"A | B | C | D","explanation":"string"}
PROMPT;

        try {
            $result = $this->aiManager->generateStructuredResponse($systemPrompt, json_encode($input));

            if (!isset($result['options'], $result['correctAnswer'], $result['explanation'])) {
                Log::error('QuestionImprovementService: invalid JSON from AI', ['raw' => $result]);
                return ['success' => false, 'message' => 'Invalid AI response format.'];
            }

            $newOptions = $result['options'];
            $newCorrectAnswer = strtoupper(trim($result['correctAnswer']));
            $newExplanation = $result['explanation'];

            // Save to database inside a transaction
            DB::transaction(function () use ($question, $newOptions, $newCorrectAnswer, $newExplanation) {
                // Delete old options
                QuestionOption::where('question_id', $question->id)->delete();

                // Insert new options with correct labels
                $labels = ['A', 'B', 'C', 'D'];
                foreach ($labels as $label) {
                    $text = $newOptions[$label] ?? '';
                    QuestionOption::create([
                        'question_id' => $question->id,
                        'option_label' => $label,
                        'option_text' => $text,
                        'is_correct' => $label === $newCorrectAnswer,
                    ]);
                }

                // Update explanation
                $question->update(['explanation' => $newExplanation]);
            });

            // Reload to return fresh data
            $question->refresh();
            $question->load('options');

            return [
                'success' => true,
                'message' => 'Question improved successfully.',
                'data' => [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'options' => $question->options->map(function ($opt) {
                        return [
                            'label' => $opt->option_label,
                            'text' => $opt->option_text,
                            'is_correct' => $opt->is_correct,
                        ];
                    }),
                    'explanation' => $question->explanation,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('QuestionImprovementService Exception: ' . $e->getMessage());
            return ['success' => false, 'message' => 'AI service error: ' . $e->getMessage()];
        }
    }
}
