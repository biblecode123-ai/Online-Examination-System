<?php

namespace App\Services\AIImport;

use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class QuestionValidationService
{
    private array $errors = [];
    private array $warnings = [];
    private array $validQuestions = [];
    private array $duplicateQuestions = [];
    private float $duplicateThreshold;

    public function __construct(?float $duplicateThreshold = null)
    {
        $this->duplicateThreshold = $duplicateThreshold ?? 0.85;
    }

    public function validate(array $questions, ?int $examId = null): array
    {
        $this->errors = [];
        $this->warnings = [];
        $this->validQuestions = [];
        $this->duplicateQuestions = [];

        foreach ($questions as $index => $q) {
            $this->validateQuestion($q, $index, $examId);
        }

        return [
            'valid' => $this->validQuestions,
            'duplicates' => $this->duplicateQuestions,
            'errors' => $this->errors,
            'warnings' => $this->warnings,
            'summary' => [
                'total' => count($questions),
                'valid' => count($this->validQuestions),
                'duplicates' => count($this->duplicateQuestions),
                'errors' => count($this->errors),
                'warnings' => count($this->warnings),
            ],
        ];
    }

    private function validateQuestion(array $q, int $index, ?int $examId): void
    {
        $prefix = "Question " . ($index + 1);

        if (empty($q['question']) || trim((string) $q['question']) === '') {
            $this->errors[] = ['question' => $index, 'message' => "{$prefix}: Empty question text"];
            return;
        }

        $validTypes = ['multiple_choice', 'true_false', 'essay', 'blank', 'matching'];
        $qType = $q['question_type'] ?? 'multiple_choice';
        if (!in_array($qType, $validTypes)) {
            $q['question_type'] = 'multiple_choice';
            $this->warnings[] = ['question' => $index, 'message' => "{$prefix}: Invalid type '{$qType}', defaulted to multiple_choice"];
        }

        if (in_array($qType, ['multiple_choice', 'true_false'])) {
            $options = $q['options'] ?? [];
            $expectedCount = $qType === 'true_false' ? 2 : 4;
            if (count($options) < 2) {
                $this->errors[] = ['question' => $index, 'message' => "{$prefix}: Insufficient options ({$expectedCount} required)"];
                return;
            }
            $hasCorrect = collect($options)->contains(fn($o) => !empty($o['is_correct']) || $o['is_correct'] === true);
            if (!$hasCorrect && empty($q['correct_answer'])) {
                $this->warnings[] = ['question' => $index, 'message' => "{$prefix}: No correct answer marked"];
            }
        }

        $validDifficulties = ['easy', 'medium', 'hard'];
        if (!empty($q['difficulty']) && !in_array($q['difficulty'], $validDifficulties)) {
            $q['difficulty'] = 'medium';
        }
        if (empty($q['difficulty'])) {
            $q['difficulty'] = 'medium';
        }

        $validBlooms = ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'];
        if (!empty($q['bloom_level']) && !in_array($q['bloom_level'], $validBlooms)) {
            $q['bloom_level'] = 'understand';
        }
        if (empty($q['bloom_level'])) {
            $q['bloom_level'] = 'understand';
        }

        if (empty($q['marks'])) $q['marks'] = 1;
        if (empty($q['estimated_time'])) $q['estimated_time'] = 60;

        if (empty($q['explanation'])) {
            $this->warnings[] = ['question' => $index, 'message' => "{$prefix}: Missing explanation"];
        }

        $duplicate = $this->checkDuplicate($q['question'], $examId);
        if ($duplicate) {
            $this->duplicateQuestions[] = ['question' => $q, 'existing_id' => $duplicate->id, 'existing_text' => $duplicate->question_text];
        } else {
            $this->validQuestions[] = $q;
        }
    }

    private function checkDuplicate(string $questionText, ?int $examId): ?Question
    {
        $normalized = $this->normalizeText($questionText);

        $exact = Question::where('question_text', $questionText)->first();
        if ($exact) return $exact;

        $existing = Question::select('id', 'question_text')->limit(500)->get();
        foreach ($existing as $e) {
            $similarity = $this->calculateSimilarity($normalized, $this->normalizeText($e->question_text));
            if ($similarity >= $this->duplicateThreshold) {
                return $e;
            }
        }

        return null;
    }

    private function normalizeText(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^\w\s]/u', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return $text;
    }

    private function calculateSimilarity(string $a, string $b): float
    {
        if ($a === $b) return 1.0;
        if (empty($a) || empty($b)) return 0.0;

        $wordsA = explode(' ', $a);
        $wordsB = explode(' ', $b);
        $intersection = count(array_intersect($wordsA, $wordsB));
        $union = count(array_unique(array_merge($wordsA, $wordsB)));

        return $union > 0 ? $intersection / $union : 0.0;
    }
}
