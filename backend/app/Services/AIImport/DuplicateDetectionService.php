<?php

namespace App\Services\AIImport;

use App\Models\Question;
use App\Models\QuestionImportItem;

/**
 * Duplicate detection for imported questions.
 *
 * §18: normalize (whitespace, punctuation, case) and compare.
 * Strategy — cheapest first, always bounded:
 *   1. exact raw-text match in the bank (index-friendly)
 *   2. Jaccard similarity on a bounded keyword candidate set
 *   3. same-job duplicates against items created earlier in the import
 *
 * Never loads the whole bank into PHP.
 */
class DuplicateDetectionService
{
    private float $threshold = 0.85;

    /**
     * @return array{question: ?Question, same_job_item_id: ?int}
     */
    public function findDuplicate(string $questionText, ?int $documentId = null): array
    {
        $normalized = $this->normalize($questionText);
        if (mb_strlen($normalized) < 10) {
            return ['question' => null, 'same_job_item_id' => null]; // too short to judge — review decides
        }

        // 1) Exact raw-text match
        $exact = Question::where('question_text', $questionText)->first();
        if ($exact) {
            return ['question' => $exact, 'same_job_item_id' => null];
        }

        // 2) Similarity on a bounded candidate set via a content-bearing keyword
        $keyword = $this->distinctiveKeyword($normalized);
        if ($keyword !== null) {
            $candidates = Question::where('question_text', 'like', '%' . $keyword . '%')
                ->select('id', 'question_text')
                ->limit(200)
                ->get();

            foreach ($candidates as $candidate) {
                $score = $this->jaccard($normalized, $this->normalize((string) $candidate->question_text));
                if ($score >= $this->threshold) {
                    return ['question' => $candidate, 'same_job_item_id' => null];
                }
            }
        }

        // 3) Earlier items in the same import job (items are created in order,
        //    so id < current max means "created before this one")
        if ($documentId !== null) {
            $items = QuestionImportItem::where('document_id', $documentId)
                ->whereNotNull('question_text')
                ->orderBy('id')
                ->get(['id', 'question_text']);

            $seen = [];
            foreach ($items as $item) {
                $itemNorm = $this->normalize((string) $item->question_text);
                if (isset($seen[$itemNorm])) {
                    continue;
                }
                $seen[$itemNorm] = true;
                if ($this->jaccard($normalized, $itemNorm) >= $this->threshold) {
                    return ['question' => null, 'same_job_item_id' => $item->id];
                }
            }
        }

        return ['question' => null, 'same_job_item_id' => null];
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s]/u', '', $text);
        $text = preg_replace('/\s+/u', ' ', $text);
        return trim($text);
    }

    private function distinctiveKeyword(string $normalized): ?string
    {
        $words = explode(' ', $normalized);
        $words = array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 5));
        if (empty($words)) {
            return null;
        }
        // middle word tends to be content-bearing
        return $words[intdiv(count($words), 2)];
    }

    private function jaccard(string $a, string $b): float
    {
        if ($a === $b) return 1.0;
        if ($a === '' || $b === '') return 0.0;

        $wa = explode(' ', $a);
        $wb = explode(' ', $b);
        $intersection = count(array_intersect($wa, $wb));
        $union = count(array_unique(array_merge($wa, $wb)));

        return $union > 0 ? $intersection / $union : 0.0;
    }
}
