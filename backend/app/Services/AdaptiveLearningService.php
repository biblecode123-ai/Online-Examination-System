<?php

namespace App\Services;

use App\Models\AdaptiveLearningSession;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\StudyQuiz;
use App\Models\StudyQuizAnswer;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AdaptiveLearningService
{
    protected AIExplanationService $explanationService;
    protected string $apiKey;
    protected string $model;
    protected string $baseUrl = 'https://api.openai.com/v1/chat/completions';

    private const MASTERY_THRESHOLD = 80;
    private const MAX_RETRY_ATTEMPTS = 5;

    public function __construct(AIExplanationService $explanationService)
    {
        $this->explanationService = $explanationService;
        $this->apiKey = env('OPENAI_API_KEY') ?? config('services.openai.key') ?? '';
        $this->model = env('OPENAI_MODEL', 'gpt-4.1-mini');
    }

    /**
     * Process a failed quiz: identify weak questions and start adaptive learning.
     */
    public function processFailedQuiz(StudyQuiz $quiz): array
    {
        $quiz->load('answers.question');

        $failedAnswers = $quiz->answers->where('is_correct', false);

        if ($failedAnswers->isEmpty()) {
            return [
                'status' => 'all_correct',
                'message' => 'Excellent! All answers were correct.',
                'adaptive_sessions' => [],
            ];
        }

        $sessions = [];
        foreach ($failedAnswers as $answer) {
            $session = $this->startAdaptiveSession(
                $quiz->student_id,
                $answer->question_id,
                $quiz->task_id
            );
            $sessions[] = $session;
        }

        return [
            'status' => 'adaptive_learning_started',
            'message' => count($sessions) . ' concepts identified for adaptive learning.',
            'failed_count' => $failedAnswers->count(),
            'adaptive_sessions' => $sessions,
        ];
    }

    /**
     * Start an adaptive learning session for a specific question.
     */
    public function startAdaptiveSession(int $studentId, int $questionId, ?int $taskId = null): array
    {
        $question = Question::with('options', 'topic', 'course', 'chapter')->findOrFail($questionId);

        $existingSession = AdaptiveLearningSession::where('student_id', $studentId)
            ->where('question_id', $questionId)
            ->where('is_mastered', false)
            ->latest()
            ->first();

        $attemptNumber = $existingSession ? $existingSession->attempt_number + 1 : 1;

        $concept = $this->extractConcept($question);
        $explanation = $this->generateAdaptiveExplanation($question, $concept);
        $easierQuestions = $this->generateEasierQuestions($question, $concept, $attemptNumber);

        $session = AdaptiveLearningSession::create([
            'student_id' => $studentId,
            'question_id' => $questionId,
            'study_plan_task_id' => $taskId,
            'concept' => $concept,
            'ai_explanation' => $explanation['full'] ?? null,
            'simple_explanation' => $explanation['simple'] ?? null,
            'real_life_example' => $explanation['example'] ?? null,
            'memory_trick' => $explanation['memory_trick'] ?? null,
            'attempt_number' => $attemptNumber,
            'difficulty_level' => $this->getDifficultyLevel($attemptNumber),
            'retry_questions' => $easierQuestions,
            'explained_at' => now(),
        ]);

        return [
            'session_id' => $session->id,
            'concept' => $concept,
            'attempt_number' => $attemptNumber,
            'explanation' => [
                'full' => $session->ai_explanation,
                'simple' => $session->simple_explanation,
                'example' => $session->real_life_example,
                'memory_trick' => $session->memory_trick,
            ],
            'retry_questions' => $easierQuestions,
            'difficulty_level' => $session->difficulty_level,
        ];
    }

    /**
     * Submit retry answers for an adaptive learning session.
     */
    public function submitRetryAnswers(int $sessionId, array $answers): array
    {
        $session = AdaptiveLearningSession::findOrFail($sessionId);

        $correctCount = 0;
        $totalCount = count($answers);

        foreach ($answers as $answer) {
            $optionId = $answer['selected_option_id'] ?? null;
            $questionId = $answer['question_id'] ?? null;

            if (!$optionId || !$questionId) continue;

            $option = QuestionOption::where('id', $optionId)
                ->where('question_id', $questionId)
                ->first();

            if ($option && $option->is_correct) {
                $correctCount++;
            }
        }

        $newAccuracy = $totalCount > 0 ? round(($correctCount / $totalCount) * 100, 2) : 0;
        $previousAccuracy = (float) $session->previous_accuracy;

        $performanceHistory = $session->performance_history ?? [];
        $performanceHistory[] = [
            'attempt' => $session->attempt_number,
            'accuracy' => $newAccuracy,
            'correct' => $correctCount,
            'total' => $totalCount,
            'date' => now()->toDateTimeString(),
        ];

        $isMastered = $newAccuracy >= self::MASTERY_THRESHOLD;
        $maxAttemptsReached = $session->attempt_number >= self::MAX_RETRY_ATTEMPTS;

        $session->update([
            'new_accuracy' => $newAccuracy,
            'is_mastered' => $isMastered,
            'performance_history' => $performanceHistory,
            'retry_at' => now(),
        ]);

        $result = [
            'session_id' => $session->id,
            'attempt_number' => $session->attempt_number,
            'new_accuracy' => $newAccuracy,
            'previous_accuracy' => $previousAccuracy,
            'improvement' => round($newAccuracy - $previousAccuracy, 2),
            'is_mastered' => $isMastered,
            'concept' => $session->concept,
        ];

        if ($isMastered) {
            $result['message'] = "Congratulations! You've mastered the concept: {$session->concept}";
            $result['status'] = 'mastered';
        } elseif ($maxAttemptsReached) {
            $result['message'] = "Maximum retry attempts reached for: {$session->concept}. Consider reviewing the material.";
            $result['status'] = 'max_attempts';
        } else {
            $newAdaptive = $this->startAdaptiveSession(
                $session->student_id,
                $session->question_id,
                $session->study_plan_task_id
            );
            $result['next_session'] = $newAdaptive;
            $result['message'] = "Keep practicing! You're improving on: {$session->concept}";
            $result['status'] = 'needs_more_practice';
        }

        return $result;
    }

    /**
     * Get all adaptive learning sessions for a student.
     */
    public function getStudentSessions(int $studentId, ?int $taskId = null): array
    {
        $query = AdaptiveLearningSession::where('student_id', $studentId)
            ->with('question:id,question_text,question_type');

        if ($taskId) {
            $query->where('study_plan_task_id', $taskId);
        }

        $sessions = $query->orderBy('created_at', 'desc')->get();

        return [
            'total_sessions' => $sessions->count(),
            'mastered' => $sessions->where('is_mastered', true)->count(),
            'in_progress' => $sessions->where('is_mastered', false)->count(),
            'sessions' => $sessions,
        ];
    }

    /**
     * Get adaptive learning summary for a student.
     */
    public function getSummary(int $studentId): array
    {
        $sessions = AdaptiveLearningSession::where('student_id', $studentId)->get();

        $mastered = $sessions->where('is_mastered', true);
        $inProgress = $sessions->where('is_mastered', false);

        $avgAttempts = $sessions->avg('attempt_number') ?? 0;
        $avgImprovement = $sessions->whereNotNull('new_accuracy')
            ->avg(fn($s) => $s->new_accuracy - $s->previous_accuracy);

        return [
            'total_concepts' => $sessions->count(),
            'mastered_concepts' => $mastered->count(),
            'in_progress' => $inProgress->count(),
            'mastery_rate' => $sessions->count() > 0
                ? round(($mastered->count() / $sessions->count()) * 100, 2)
                : 0,
            'average_attempts_to_master' => round($avgAttempts, 1),
            'average_improvement' => round($avgImprovement ?? 0, 2),
            'weak_concepts' => $inProgress->map(fn($s) => [
                'concept' => $s->concept,
                'attempt_number' => $s->attempt_number,
                'latest_accuracy' => $s->new_accuracy,
            ])->toArray(),
        ];
    }

    /**
     * Extract the core concept from a question.
     */
    private function extractConcept(Question $question): string
    {
        $topicName = $question->topic?->topic_name ?? '';
        $questionPreview = substr($question->question_text, 0, 100);

        if (!empty($topicName)) {
            return $topicName;
        }

        return $questionPreview . (strlen($question->question_text) > 100 ? '...' : '');
    }

    /**
     * Generate an adaptive explanation using AI.
     */
    private function generateAdaptiveExplanation(Question $question, string $concept): array
    {
        if (empty($this->apiKey)) {
            return $this->generateFallbackExplanation($question, $concept);
        }

        $question->loadMissing('options');

        $correctAnswer = '';
        $optionsText = '';
        foreach ($question->options as $option) {
            $optionsText .= "- {$option->option_text}\n";
            if ($option->is_correct) {
                $correctAnswer = $option->option_text;
            }
        }

        $prompt = "A student is struggling with this concept: {$concept}\n\n"
            . "Question: {$question->question_text}\n"
            . ($optionsText ? "Options:\n{$optionsText}\n" : "")
            . "Correct Answer: {$correctAnswer}\n\n"
            . "Please provide:\n"
            . "1. FULL_EXPLANATION: A clear, detailed explanation of the concept\n"
            . "2. SIMPLE_EXPLANATION: The same concept explained in very simple language a 10-year-old could understand\n"
            . "3. REAL_LIFE_EXAMPLE: A real-world everyday example that makes this concept obvious\n"
            . "4. MEMORY_TRICK: A fun mnemonic or memory trick to remember this concept\n\n"
            . "Format your response exactly like this:\n"
            . "FULL_EXPLANATION: [your explanation]\n"
            . "SIMPLE_EXPLANATION: [your simple explanation]\n"
            . "REAL_LIFE_EXAMPLE: [your example]\n"
            . "MEMORY_TRICK: [your memory trick]";

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl, [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are a friendly, patient tutor who explains concepts in the simplest way possible.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 1500,
                ]);

            if ($response->successful()) {
                $content = $response->json('choices.0.message.content', '');
                return $this->parseExplanation($content);
            }
        } catch (\Exception $e) {
            Log::error('AdaptiveLearningService AI error: ' . $e->getMessage());
        }

        return $this->generateFallbackExplanation($question, $concept);
    }

    /**
     * Parse the AI response into structured parts.
     */
    private function parseExplanation(string $content): array
    {
        $result = [
            'full' => $content,
            'simple' => $content,
            'example' => '',
            'memory_trick' => '',
        ];

        if (preg_match('/SIMPLE_EXPLANATION:\s*(.+?)(?=\nREAL_LIFE_EXAMPLE:|$)/s', $content, $matches)) {
            $result['simple'] = trim($matches[1]);
        }
        if (preg_match('/REAL_LIFE_EXAMPLE:\s*(.+?)(?=\nMEMORY_TRICK:|$)/s', $content, $matches)) {
            $result['example'] = trim($matches[1]);
        }
        if (preg_match('/MEMORY_TRICK:\s*(.+?)$/s', $content, $matches)) {
            $result['memory_trick'] = trim($matches[1]);
        }

        return $result;
    }

    /**
     * Generate fallback explanation without AI.
     */
    private function generateFallbackExplanation(Question $question, string $concept): array
    {
        $explanation = $question->explanation ?? "This question tests your understanding of {$concept}.";
        return [
            'full' => $explanation,
            'simple' => $explanation,
            'example' => "Think about how {$concept} applies in everyday life.",
            'memory_trick' => "Try to associate {$concept} with something familiar to you.",
        ];
    }

    /**
     * Generate easier questions for retry based on the original question.
     */
    private function generateEasierQuestions(Question $originalQuestion, string $concept, int $attemptNumber): array
    {
        $topicId = $originalQuestion->topic_id;

        $existingQuestionIds = AdaptiveLearningSession::where('student_id', auth()->id())
            ->where('question_id', $originalQuestion->id)
            ->pluck('retry_questions')
            ->flatten()
            ->pluck('question_id')
            ->toArray();

        $excludeIds = array_merge([$originalQuestion->id], $existingQuestionIds);

        $easierQuestions = Question::where('topic_id', $topicId)
            ->where('approved', true)
            ->whereNotIn('id', $excludeIds)
            ->inRandomOrder()
            ->limit(max(3 - $attemptNumber + 1, 1))
            ->get()
            ->map(function ($q) {
                $q->load('options:id,question_id,option_text');
                return [
                    'question_id' => $q->id,
                    'question_text' => $q->question_text,
                    'question_type' => $q->question_type,
                    'options' => $q->options->map(fn($o) => [
                        'id' => $o->id,
                        'option_text' => $o->option_text,
                    ]),
                ];
            })
            ->toArray();

        return $easierQuestions;
    }

    /**
     * Get difficulty level based on attempt number.
     */
    private function getDifficultyLevel(int $attemptNumber): string
    {
        return match(true) {
            $attemptNumber <= 1 => 'easy',
            $attemptNumber <= 3 => 'very_easy',
            default => 'basic',
        };
    }
}
