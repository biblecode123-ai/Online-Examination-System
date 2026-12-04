<?php

namespace App\Services\AIImport;

use App\Models\SourceDocument;
use App\Models\DocumentChunk;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Jobs\GenerateVisualizationJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AIImportService
{
    private DocumentExtractionService $extractionService;
    private AIProviderManager $aiManager;
    private PromptBuilder $promptBuilder;
    private QuestionValidationService $validationService;

    public function __construct()
    {
        $this->extractionService = new DocumentExtractionService();
        $this->aiManager = new AIProviderManager();
        $this->promptBuilder = new PromptBuilder();
        $this->validationService = new QuestionValidationService();
    }

    public function processChunks(SourceDocument $document): void
    {
        $chunks = $document->chunks()->where('status', 'pending')->get();

        foreach ($chunks as $chunk) {
            $this->processChunk($chunk);
        }

        $failedCount = $document->chunks()->where('status', 'failed')->count();
        $completedCount = $document->chunks()->where('status', 'completed')->count();

        $document->update([
            'status' => $failedCount > 0 ? 'failed' : 'processed',
            'processing_finished_at' => now(),
            'processing_time' => $document->processing_started_at
                ? now()->diffInSeconds($document->processing_started_at)
                : 0,
            'questions_found' => $document->chunks()->sum('questions_generated'),
            'errors_count' => $failedCount,
        ]);
    }

    public function processChunk(DocumentChunk $chunk): void
    {
        $chunk->update(['status' => 'processing']);

        try {
            $document = $chunk->document;

            $mode = $document->import_mode ?? 'extraction';
            $this->buildContext($document);

            $prompts = $mode === 'generation'
                ? $this->promptBuilder->buildGenerationPrompt($chunk->text)
                : $this->promptBuilder->buildExtractionPrompt($chunk->text);

            $startTime = microtime(true);
            $result = $this->aiManager->generateStructuredResponse($prompts['system'], $prompts['user']);
            $elapsed = microtime(true) - $startTime;

            $questions = $result['questions'] ?? [];
            $validated = $this->validationService->validate($questions, $document->id);

            $chunk->update([
                'status' => 'completed',
                'questions_generated' => count($questions),
                'processing_time' => round($elapsed, 2),
                'ai_response' => array_merge($result, ['validated' => $validated]),
            ]);
        } catch (\Throwable $e) {
            Log::error("Chunk {$chunk->id} processing failed: " . $e->getMessage());

            $chunk->update([
                'status' => $chunk->retry_count >= 3 ? 'failed' : 'retrying',
                'error' => $e->getMessage(),
                'retry_count' => $chunk->retry_count + 1,
            ]);

            if ($chunk->retry_count < 3) {
                $chunk->update(['status' => 'pending']);
            }
        }
    }

    private function buildContext(SourceDocument $document): void
    {
        $settings = $document->settings ?? [];

        $this->promptBuilder
            ->setContext('language', $document->language ?? 'en')
            ->setContext('question_type', $settings['question_type'] ?? 'multiple_choice')
            ->setContext('difficulty', $settings['difficulty'] ?? 'medium')
            ->setContext('bloom_level', $settings['bloom_level'] ?? 'auto')
            ->setContext('department', $settings['department'] ?? '')
            ->setContext('course', $settings['course'] ?? '')
            ->setContext('chapter', $settings['chapter'] ?? '')
            ->setContext('topic', $settings['topic'] ?? '');
    }

    public function importValidatedQuestions(SourceDocument $document, ?int $examId = null): array
    {
        $imported = 0;
        $skipped = 0;
        $errors = 0;
        $importedQuestionIds = [];

        $chunks = $document->chunks()->where('status', 'completed')->get();

        DB::beginTransaction();
        try {
            foreach ($chunks as $chunk) {
                $response = $chunk->ai_response ?? [];
                $validated = $response['validated'] ?? [];
                $validQuestions = $validated['valid'] ?? [];

                foreach ($validQuestions as $q) {
                    try {
                        $question = $this->importSingleQuestion($q, $examId);
                        $importedQuestionIds[] = $question->id;
                        $imported++;
                    } catch (\Throwable $e) {
                        Log::error("Failed to import question: " . $e->getMessage());
                        $errors++;
                    }
                }

                $skipped += count($validated['duplicates'] ?? []);
            }

            $document->update([
                'status' => 'imported',
                'questions_imported' => $imported,
                'questions_skipped' => $skipped,
                'duplicates_found' => $skipped,
            ]);

            DB::commit();

            if (!empty($importedQuestionIds)) {
                foreach ($importedQuestionIds as $questionId) {
                    GenerateVisualizationJob::dispatch($questionId);
                }
                Log::info("Dispatched visualization jobs for " . count($importedQuestionIds) . " imported questions");
            }

            return [
                'imported' => $imported,
                'skipped' => $skipped,
                'errors' => $errors,
                'visualizations_queued' => count($importedQuestionIds),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function importSingleQuestion(array $q, ?int $examId): Question
    {
        $topicId = null;
        if (!empty($q['topic'])) {
            $topic = Topic::firstOrCreate(
                ['topic_name' => $q['topic']],
                ['created_at' => now(), 'updated_at' => now()]
            );
            $topicId = $topic->id;
        }

        $question = Question::create([
            'question_text' => $q['question'],
            'question_type' => $q['question_type'] ?? 'multiple_choice',
            'exam_id' => $examId,
            'topic_id' => $topicId,
            'answer' => $q['correct_answer'] ?? null,
            'explanation' => $q['explanation'] ?? null,
            'difficulty' => $q['difficulty'] ?? 'medium',
            'domain' => $q['bloom_level'] ?? 'understand',
            'points' => $q['marks'] ?? 1,
            'created_by' => auth()->id() ?? 1,
        ]);

        $options = $q['options'] ?? [];
        foreach ($options as $opt) {
            QuestionOption::create([
                'question_id' => $question->id,
                'option_label' => $opt['label'] ?? 'A',
                'option_text' => $opt['text'] ?? '',
                'is_correct' => !empty($opt['is_correct']),
            ]);
        }

        return $question;
    }

    public function getPreviewData(SourceDocument $document): array
    {
        $allQuestions = [];
        $chunks = $document->chunks()->where('status', 'completed')->get();

        foreach ($chunks as $chunk) {
            $response = $chunk->ai_response ?? [];
            $validated = $response['validated'] ?? [];
            $questions = $validated['valid'] ?? [];
            $duplicates = $validated['duplicates'] ?? [];

            foreach ($questions as &$q) {
                $q['chunk_id'] = $chunk->id;
                $q['status'] = 'valid';
            }
            foreach ($duplicates as &$d) {
                $d['question']['chunk_id'] = $chunk->id;
                $d['question']['status'] = 'duplicate';
                $d['question']['existing_id'] = $d['existing_id'] ?? null;
                $questions[] = $d['question'];
            }

            $allQuestions = array_merge($allQuestions, $questions);
        }

        return [
            'questions' => $allQuestions,
            'summary' => [
                'total' => count($allQuestions),
                'valid' => collect($allQuestions)->where('status', 'valid')->count(),
                'duplicates' => collect($allQuestions)->where('status', 'duplicate')->count(),
            ],
        ];
    }
}
