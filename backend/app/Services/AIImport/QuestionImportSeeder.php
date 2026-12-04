<?php

namespace App\Services\AIImport;

use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionImportItem;
use App\Models\QuestionOption;
use App\Models\SourceDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Seeds APPROVED import items into the production question bank.
 *
 * Convention-critical (verified against the live bank):
 *  - questions.answer stores the CORRECT OPTION TEXT (not a letter)
 *  - question_options.option_label is unused (null in existing data)
 *  - question_options.is_correct marks the correct option
 *  - exam attachment goes through the exam_questions pivot, never exam_id
 *  - blueprint IDs come only from admin-selected existing entities
 *  - every created question is approved=1, created_by = uploader
 *
 * Everything runs inside a transaction; a failing question fails alone.
 */
class QuestionImportSeeder
{
    /**
     * Import approved items of a document.
     *
     * @param  int[]|null  $itemIds  restrict to specific items (bulk import)
     * @param  array  $duplicateActions  itemId => 'skip'|'import'|'replace'
     * @param  int|null  $examId  attach imported questions to this exam via pivot
     * @return array{imported:int, skipped:int, failed:int, replaced:int}
     */
    public function importApproved(SourceDocument $document, ?array $itemIds = null, array $duplicateActions = [], ?int $examId = null): array
    {
        $query = QuestionImportItem::where('document_id', $document->id)
            ->where('review_status', 'approved');

        if ($itemIds !== null) {
            $query->whereIn('id', $itemIds);
        }

        $items = $query->get();
        $createdBy = $document->uploaded_by; // never hardcode a user id

        $imported = 0;
        $skipped = 0;
        $failed = 0;
        $replaced = 0;

        foreach ($items as $item) {
            // Duplicate policy: explicit skip, or default to skip for detected duplicates
            if (($duplicateActions[$item->id] ?? null) === 'skip'
                || ($item->duplicate_status === 'duplicate' && !isset($duplicateActions[$item->id]))) {
                $item->update(['import_status' => 'skipped', 'error_message' => 'Skipped: potential duplicate']);
                $skipped++;
                continue;
            }

            DB::beginTransaction();
            try {
                $this->validateForImport($item);

                $replaceId = null;
                if (($duplicateActions[$item->id] ?? null) === 'replace' && $item->duplicate_of_question_id) {
                    $replaceId = $item->duplicate_of_question_id;
                }

                $question = $this->seedQuestion($item, $createdBy);

                if ($replaceId) {
                    $existing = Question::find($replaceId);
                    if ($existing) {
                        $pivotRows = DB::table('exam_questions')->where('question_id', $existing->id)->get();
                        $existing->delete(); // SoftDeletes on questions keeps history
                        foreach ($pivotRows as $row) {
                            DB::table('exam_questions')->updateOrInsert(
                                ['exam_id' => $row->exam_id, 'question_id' => $question->id],
                                ['order_number' => $row->order_number, 'points' => $row->points, 'updated_at' => now()]
                            );
                        }
                        $replaced++;
                    }
                }

                if ($examId && Exam::whereKey($examId)->exists()) {
                    $maxOrder = (int) DB::table('exam_questions')->where('exam_id', $examId)->max('order_number');
                    DB::table('exam_questions')->insert([
                        'exam_id' => $examId,
                        'question_id' => $question->id,
                        'order_number' => $maxOrder + 1,
                        'points' => $question->points ?? 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $item->update([
                    'import_status' => 'imported',
                    'imported_question_id' => $question->id,
                    'error_message' => null,
                ]);

                DB::commit();
                $imported++;
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error('Import item seeding failed', ['item_id' => $item->id, 'error' => $e->getMessage()]);
                $item->update([
                    'import_status' => 'failed',
                    'error_message' => 'Import failed: ' . $e->getMessage(),
                ]);
                $failed++;
            }
        }

        $document->update([
            'questions_imported' => (int) QuestionImportItem::where('document_id', $document->id)->where('import_status', 'imported')->count(),
            'questions_skipped' => (int) QuestionImportItem::where('document_id', $document->id)->where('import_status', 'skipped')->count(),
        ]);

        return ['imported' => $imported, 'skipped' => $skipped, 'failed' => $failed, 'replaced' => $replaced];
    }

    /** Final gate before touching the production bank. */
    private function validateForImport(QuestionImportItem $item): void
    {
        if (trim((string) $item->question_text) === '') {
            throw new \RuntimeException('Question text is empty');
        }

        $options = $item->options ?? [];
        if ($item->question_type === 'multiple_choice') {
            if (count($options) < 2) {
                throw new \RuntimeException('Question has fewer than 2 options');
            }
            if (!collect($options)->contains(fn ($o) => !empty($o['is_correct']))) {
                throw new \RuntimeException('No correct option selected');
            }
        }
    }

    private function seedQuestion(QuestionImportItem $item, ?int $createdBy): Question
    {
        $options = collect($item->options ?? []);
        $correctOption = $options->firstWhere('is_correct', true);

        $question = Question::create([
            'question_text' => $item->question_text,
            'question_type' => $item->question_type,
            'answer' => $correctOption['text'] ?? null,
            'explanation' => $item->explanation,
            'difficulty' => in_array($item->difficulty, ['easy', 'medium', 'hard']) ? $item->difficulty : null,
            'bloom_level' => $item->bloom_level,
            // Bank convention: imported questions are immediately approved
            'approved' => true,
            'created_by' => $createdBy,
            // Blueprint references — only what the admin explicitly selected
            'course_id' => $item->course_id,
            'chapter_id' => $item->chapter_id,
            'topic_id' => $item->topic_id,
            'sub_topic_id' => $item->sub_topic_id,
        ]);

        foreach ($options as $opt) {
            QuestionOption::create([
                'question_id' => $question->id,
                'option_label' => null, // bank convention: labels unused
                'option_text' => $opt['text'],
                'is_correct' => !empty($opt['is_correct']),
            ]);
        }

        return $question;
    }
}
