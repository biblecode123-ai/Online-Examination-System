<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\AIQuestionExplanation;
use App\Services\AIImport\AIProviderManager;
use Illuminate\Support\Facades\Log;

class AIExplanationService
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

    /**
     * Get or generate AI explanation for a question and student's answer.
     *
     * @param \App\Models\Question $question
     * @param string $studentAnswer
     * @return string|null
     */
    public function getExplanation(Question $question, string $studentAnswer): ?string
    {
        $this->aiManager->setFeature('explanation');

        // 0. Guard: no AI tutoring content while an active test/gaming attempt
        //    is running anywhere. Study-mode attempts never block. Checked
        //    before the cache lookup so cached explanations are withheld too.
        $this->assertNoActiveTestAttempt($question, $this->userId);

        // 1. Check database cache
        $cached = AIQuestionExplanation::where('question_id', $question->id)
            ->where('student_answer', $studentAnswer)
            ->first();

        if ($cached) {
            Log::info("AI Explanation cache HIT for question ID: {$question->id}");
            return $cached->ai_explanation;
        }

        Log::info("AI Explanation cache MISS for question ID: {$question->id}. Generating via AIProviderManager...");

        // 2. Generate with AI using the multi-provider failover chain
        $explanation = $this->generateWithAI($question, $studentAnswer);

        if ($explanation) {
            // 3. Save to database cache
            try {
                AIQuestionExplanation::create([
                    'question_id' => $question->id,
                    'student_answer' => $studentAnswer,
                    'ai_explanation' => $explanation,
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to cache AI Explanation: " . $e->getMessage());
            }
        }

        return $explanation;
    }

    /**
     * Block the request when the user holds an active (started/in_progress)
     * attempt in a timed mode ('test'/'gaming'/'real_state') on any exam —
     * including the question's own exam. Study attempts never block.
     *
     * @throws AIExplanationForbiddenException
     */
    protected function assertNoActiveTestAttempt(Question $question, ?int $userId): void
    {
        if ($userId === null) {
            return; // Not authenticated: controllers reject before reaching here.
        }

        $activeTimedMode = ExamAttempt::where('user_id', $userId)
            ->whereIn('status', ['started', 'in_progress'])
        ;

        $modeColumn = \Schema::hasColumn('exam_attempts', 'mode') ? 'mode' : null;
        if ($modeColumn !== null) {
            $activeTimedMode->where(function (\Illuminate\Database\Eloquent\Builder $q) {
                $q->whereNotIn('mode', ['study'])
                  ->orWhereNull('mode');
            });
        }

        $active = $activeTimedMode->first(['id', 'exam_id']);

        if ($active !== null) {
            throw new AIExplanationForbiddenException((int) $active->id, (int) $active->exam_id);
        }
    }

    /**
     * Generate explanation using AIProviderManager's multi-provider failover chain.
     */
    protected function generateWithAI(Question $question, string $studentAnswer): ?string
    {
        // Fail fast if no AI provider is configured
        if (!$this->aiManager->isConfigured()) {
            Log::error('AIExplanationService: AI provider is not configured.');
            return null;
        }

        // Load options relation if not loaded
        if (!$question->relationLoaded('options')) {
            $question->load('options');
        }

        $questionText = $question->question_text;
        $manualExplanation = $question->explanation ?? 'No manual explanation provided.';

        // Find correct answer & options context
        $correctAnswer = '';
        $optionsText = '';
        if ($question->options->isNotEmpty()) {
            foreach ($question->options as $option) {
                $label = $option->option_label ?? '';
                $optionsText .= "- Option " . ($label ? "{$label}: " : "") . $option->option_text . "\n";
                if ($option->is_correct) {
                    $correctAnswer = ($label ? "{$label} - " : "") . $option->option_text;
                }
            }
        } else {
            $correctAnswer = $question->answer ?? 'Not specified';
        }

        $systemPrompt = "You are a professional educational tutor designed to help students learn effectively. Return your response in beautifully formatted markdown.";

        $userPrompt = "You are a premium, supportive, and educational AI Tutor. Explain this question to a student who is studying.\n\n"
            . "Question: {$questionText}\n"
            . ($optionsText ? "Options:\n{$optionsText}\n" : "")
            . "Student's Selected Answer: {$studentAnswer}\n"
            . "Correct Answer: {$correctAnswer}\n"
            . "Base/Manual Explanation: {$manualExplanation}\n\n"
            . "Requirements:\n"
            . "- Explain the core concept deeply in clear, beginner-friendly language.\n"
            . "- Explain why the correct answer is correct.\n"
            . "- Gently explain why the wrong options (especially the student's selected answer if wrong) are wrong.\n"
            . "- Provide a real-world example to clarify the concept.\n"
            . "- Provide a memory trick or mnemonic to help them retain this knowledge.\n"
            . "- Encourage learning and stay highly supportive.\n\n"
            . "Format the response using clean Markdown with headings, bullet points, and key points highlighted in bold.";

        try {
            $result = $this->aiManager->generateText($systemPrompt, $userPrompt);

            if (empty($result)) {
                Log::error('AIExplanationService: empty response from AI provider');
                return null;
            }

            Log::info("AI Explanation generated for question ID: {$question->id}", [
                'provider' => $this->aiManager->getProviderName(),
                'model' => $this->aiManager->getModelName(),
            ]);

            return $result;

        } catch (\Throwable $e) {
            Log::error('AIExplanationService Exception: ' . $e->getMessage());
            return null;
        }
    }
}
