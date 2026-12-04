<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

use App\Models\Question;
use App\Services\AI\OpenAIService;
use Illuminate\Support\Facades\Log;

class CleanupAndExplainQuestions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'questions:cleanup-and-explain {--limit=50 : Number of questions to process} {--dry-run : Only report without saving changes}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cleanup and add explanations to questions in batches.';

    protected $aiService;

    private int $succeeded = 0;
    private int $failed = 0;
    private int $skippedNoAnswer = 0;
    private int $skippedUncertain = 0;

    public function __construct(OpenAIService $aiService)
    {
        parent::__construct();
        $this->aiService = $aiService;
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $limit = (int) $this->option('limit');
        $dryRun = $this->option('dry-run');

        if (!$this->aiService->isConfigured()) {
            $this->error('AI Service is not configured.');
            return Command::FAILURE;
        }

        $this->info("Starting cleanup for $limit questions. Dry run: " . ($dryRun ? 'yes' : 'no'));

        // Find questions where explanation is null, empty, or whitespace
        $questions = Question::where(function ($query) {
            $query->whereNull('explanation')
                  ->orWhere('explanation', '=', '')
                  ->orWhereRaw('TRIM(explanation) = ?', ['']);
        })->take($limit)->get();

        // Non-Latin text (Amharic and other scripts) cannot be explained reliably
        // by the configured provider, so skip it rather than storing an answer
        // that may not correspond to the question.
        $questions = $questions->filter(function ($q) {
            return mb_check_encoding($q->question_text, 'UTF-8')
                && ! preg_match('/[^\x00-\x7F]/', $q->question_text);
        })->values();

        if ($questions->isEmpty()) {
            $this->info('No questions found missing explanations.');
            return Command::SUCCESS;
        }

        foreach ($questions as $question) {
            $this->info("Processing Question ID: {$question->id}");

            // Resolve the correct answer. The questions.answer column is null on
            // a large share of legacy questions, so fall back to the option
            // flagged is_correct rather than prompting the model with a blank.
            $answer = $this->resolveCorrectAnswer($question);

            if ($answer === null) {
                $this->warn("Skipping Q#{$question->id}: no correct answer could be resolved.");
                $this->skippedNoAnswer++;
                continue;
            }

            // 1. Clean formatting (Rule 4)
            $cleanedQuestion = $this->cleanFormatting($question->question_text);

            // 2. Generate Explanation via AI (Rule 3)
            try {
                $systemPrompt = "You are an expert academic tutor. Generate a concise, educational explanation for the correct answer to the given question. Follow the rules:
                    1. Clearly explain why the correct answer is correct.
                    2. Be concise.
                    3. Use academic language.
                    4. Do not fabricate information.
                    5. If you are not confident the given answer is correct, reply with exactly: UNCERTAIN
                    Return ONLY the explanation text.";

                $userPrompt = "Question: {$cleanedQuestion}\nCorrect Answer: {$answer}";
                $explanation = $this->aiService->generateText($systemPrompt, $userPrompt);
            } catch (\Exception $e) {
                $this->error("AI failed for Q#{$question->id}: " . $e->getMessage());
                $this->failed++;
                continue;
            }

            // 3. Validation (Rule 7, 15)
            if (empty(trim($explanation)) || strlen($explanation) < 10) {
                $this->warn("Skipping Q#{$question->id} due to invalid AI response.");
                $this->failed++;
                continue;
            }

            // Never store a placeholder. An explanation that only restates the
            // question adds nothing and hides the fact that it was not written.
            if (str_contains($explanation, 'Mock explanation due to AI configuration')) {
                $this->warn("Skipping Q#{$question->id}: provider returned a placeholder.");
                $this->failed++;
                continue;
            }

            if (str_starts_with(trim($explanation), 'UNCERTAIN')) {
                $this->warn("Skipping Q#{$question->id}: model was not confident in the answer key.");
                $this->skippedUncertain++;
                continue;
            }

            if ($dryRun) {
                $this->info("Would update Q#{$question->id} with explanation: " . substr($explanation, 0, 50) . "...");
            } else {
                $question->update([
                    'question_text' => $cleanedQuestion,
                    'explanation' => $explanation,
                ]);
                $this->info("Updated Q#{$question->id}");
                $this->succeeded++;
            }
        }

        $this->info(sprintf(
            'Done. updated=%d skipped(no answer)=%d skipped(uncertain)=%d failed=%d',
            $this->succeeded,
            $this->skippedNoAnswer,
            $this->skippedUncertain,
            $this->failed
        ));

        return Command::SUCCESS;
    }

    /**
     * Resolve the correct answer text, preferring questions.answer and falling
     * back to the option flagged is_correct.
     */
    private function resolveCorrectAnswer(Question $question): ?string
    {
        $answer = trim((string) $question->answer);

        if ($answer !== '') {
            return $answer;
        }

        $correct = $question->questionOptions()
            ->where('is_correct', true)
            ->first();

        if (! $correct) {
            return null;
        }

        $text = trim((string) $correct->option_text);
        $label = trim((string) $correct->option_label);

        return $text !== '' ? ($label !== '' ? "{$label}. {$text}" : $text) : null;
    }

    private function cleanFormatting($text)
    {
        // Rule 4: Simple clean
        return trim(preg_replace('/\s+/', ' ', $text));
    }
}
