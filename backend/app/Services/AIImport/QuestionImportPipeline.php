<?php

namespace App\Services\AIImport;

use App\Models\Question;
use App\Models\QuestionImportItem;
use App\Models\SourceDocument;
use Illuminate\Support\Facades\Log;

/**
 * Runs the deterministic (no-AI) import pipeline for a document:
 *
 *   extract (already done) → parse pages → create items → validate → duplicate detection
 *
 * Extraction NEVER invents content: what the parser cannot confidently
 * read simply stays absent, and the affected item lands in needs_review
 * or invalid instead.
 *
 * Optional AI enrichment can later hook into enrichItem() without the
 * pipeline depending on it in any way.
 */
class QuestionImportPipeline
{
    public function __construct(
        private DeterministicQuestionParser $parser,
        private DuplicateDetectionService $duplicateDetector,
    ) {}

    /**
     * Parse a chunk's text into import items (deterministic — no AI).
     */
    public function processChunk(\App\Models\DocumentChunk $chunk): void
    {
        $chunk->update(['status' => 'processing']);

        try {
            $document = $chunk->document;

            $pageTexts = [];
            if (!empty($chunk->start_page) && !empty($chunk->end_page)) {
                // Chunk covers a page range — re-extract those pages for attribution
                $extractor = new DocumentExtractionService();
                $full = $extractor->extract($document->storage_path, $document->mime_type);
                foreach ($full['page_texts'] as $pageNum => $text) {
                    if ($pageNum >= $chunk->start_page && $pageNum <= $chunk->end_page) {
                        $pageTexts[$pageNum] = $text;
                    }
                }
            } else {
                $pageTexts = [1 => $chunk->text];
            }

            $parsed = $this->parser->parsePages($pageTexts);

            $created = 0;
            foreach ($parsed as $q) {
                $this->createItem($document, $chunk, $q);
                $created++;
            }

            $chunk->update([
                'status' => 'completed',
                'questions_generated' => $created,
                'processing_time' => 0,
                'ai_response' => ['parser' => 'deterministic', 'questions' => $created],
            ]);
        } catch (\Throwable $e) {
            Log::error("Deterministic chunk {$chunk->id} processing failed: " . $e->getMessage());

            $chunk->update([
                'status' => $chunk->retry_count >= 3 ? 'failed' : 'pending',
                'error' => $e->getMessage(),
                'retry_count' => $chunk->retry_count + 1,
            ]);

            if ($chunk->status === 'pending') {
                throw $e; // let the queue retry
            }
        }
    }

    private function createItem(SourceDocument $document, \App\Models\DocumentChunk $chunk, array $q): void
    {
        $questionText = $q['question_text'] ?? '';
        $options = $q['options'] ?? [];

        // --- Deterministic validation (§17): missing answer/options → needs_review, not invalid
        $errors = [];
        if (trim($questionText) === '') {
            $errors[] = 'Question text is empty';
        }
        if (count($options) < 2) {
            $errors[] = 'Fewer than 2 options detected';
        }
        if (empty($q['answer_letter'])) {
            $errors[] = 'No answer detected';
        } elseif ($q['answer_letter'] && count($options) > 0) {
            $idx = ord($q['answer_letter']) - ord('A');
            if (!isset($options[$idx])) {
                $errors[] = "Answer {$q['answer_letter']} does not match any option";
            }
        }

        $validationStatus = 'valid';
        if (count($errors) > 0) {
            $validationStatus = (trim($questionText) === '' || count($options) < 2) ? 'invalid' : 'needs_review';
        }

        // --- Duplicate detection (existing bank + same job)
        $dup = $this->duplicateDetector->findDuplicate($questionText, $document->id);
        $duplicateOf = $dup['question'];
        $sameJobId = $dup['same_job_item_id'];

        $optionCount = count($options);
        $type = $this->inferQuestionType($q, $optionCount);

        QuestionImportItem::create([
            'document_id' => $document->id,
            'chunk_id' => $chunk->id,
            'source_page' => $q['source_page'] ?? null,
            'source_question_number' => $q['source_question_number'] ?? null,
            'raw_text' => $q['question_text'] ?? null,
            'question_text' => $questionText ?: null,
            'options' => $options ?: null,
            'answer_source' => $q['answer_source'] ?? null,
            'explanation' => $q['explanation'] ?? null,
            'explanation_source' => $q['explanation_source'] ?? null,
            'question_type' => $type,
            'difficulty' => null,               // §34: never invent difficulty
            'bloom_level' => null,              // §34: never invent bloom level
            'mapping_status' => 'needs_review', // blueprint mapping happens in review UI
            'validation_status' => $validationStatus,
            'validation_errors' => $errors ?: null,
            'duplicate_status' => ($duplicateOf || $sameJobId) ? 'duplicate' : 'unique',
            'duplicate_of_question_id' => $duplicateOf?->id,
            'error_message' => $sameJobId ? "Duplicate of question #{$sameJobId} in this import" : null,
        ]);
    }

    /**
     * Map to an EXISTING bank question type (§14). No new types are created.
     */
    private function inferQuestionType(array $q, int $optionCount): string
    {
        $opts = collect($q['options'] ?? []);
        $texts = $opts->map(fn ($o) => mb_strtolower(trim($o['text'])));

        $isTrueFalse = $optionCount === 2
            && $texts->contains(fn ($t) => in_array($t, ['true', 'correct'], true))
            && $texts->contains(fn ($t) => in_array($t, ['false', 'incorrect'], true));

        return $isTrueFalse ? 'true_false' : 'multiple_choice';
    }

    /**
     * OPTIONAL AI hook — never called by the core pipeline.
     * A future enrichment job can fill difficulty/bloom/mapping here
     * and the review UI will simply show the suggestions.
     */
    public function enrichItem(QuestionImportItem $item): void
    {
        // intentionally empty in the deterministic-only build
    }
}
