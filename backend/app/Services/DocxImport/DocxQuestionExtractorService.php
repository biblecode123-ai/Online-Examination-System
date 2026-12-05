<?php

namespace App\Services\DocxImport;

use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;

/**
 * Parses a Word document (following the downloadable template) into reviewable
 * question drafts that match the frontend's DocxQuestionDraft payload.
 *
 * A question block starts with a line like:
 *
 *   Q: 1
 *   Type: multiple_choice
 *   Points: 2
 *   Difficulty: medium
 *   Bloom: understand
 *   Instructions: Select the single best answer.
 *   Question: What is ...?
 *   A) Option one
 *   B) Option two *
 *   Answer: B
 *   Explanation: ...
 *
 * Matching blocks additionally use "Column A:", "Column B:" and "Matches:".
 */
class DocxQuestionExtractorService
{
    public const TYPES = ['multiple_choice', 'true_false', 'matching', 'blank', 'essay'];

    public function __construct(private DocxTaxonomyResolver $taxonomyResolver)
    {
    }

    /** Field labels accepted inside a block. */
    private const FIELD_MAP = [
        'type' => 'question_type',
        'points' => 'points',
        'difficulty' => 'difficulty',
        'bloom' => 'bloom_level',
        'bloom level' => 'bloom_level',
        'bloom_level' => 'bloom_level',
        'instructions' => 'instructions',
        'instruction' => 'instructions',
        'question' => 'question_text',
        'answer' => 'answer',
        'answer key' => 'answer',
        'correct answer' => 'answer',
        'explanation' => 'explanation',
        'reference' => 'reference',
        'section' => 'section_title',
        'passage' => 'passage_content',
        'course' => 'course',
        'chapter' => 'chapter',
        'topic' => 'topic',
    ];

    /**
     * @return array{drafts: array<int, array>, warnings: array<int, string>}
     */
    public function extractFile(string $absolutePath): array
    {
        $lines = $this->readLines($absolutePath);
        $blocks = $this->splitBlocks($lines);

        $drafts = [];
        $warnings = [];
        $position = 0;

        foreach ($blocks as $block) {
            $draft = $this->parseBlock($block);
            if ($draft === null) {
                continue;
            }

            // Skip the "copy and fill" placeholder block from the template.
            if ($this->isPlaceholderBlock($draft)) {
                continue;
            }

            $position++;
            $draft['position'] = $position;
            $draft['source_number'] = $draft['source_number'] ?? null;

            [$payload, $problems] = $this->revalidate($draft);
            $payload['position'] = $position;
            $drafts[] = [
                'position' => $position,
                'question_type' => $payload['question_type'],
                'payload' => $payload,
                'problems' => $problems,
            ];
        }

        if ($drafts === []) {
            $warnings[] = 'No question blocks were detected. Each question must begin with a line such as "Q: 1".';
        }

        return ['drafts' => $drafts, 'warnings' => $warnings];
    }

    /**
     * Normalise a draft payload and compute its validation problems.
     *
     * @return array{0: array, 1: array<int, array{code: string, message: string}>}
     */
    public function revalidate(array $draft): array
    {
        [$payload, $taxonomyProblems] = $this->normalizePayload($draft);
        $problems = array_merge($this->problems($payload), $taxonomyProblems);

        return [$payload, $problems];
    }

    /* ── reading ─────────────────────────────────────────────── */

    private function readLines(string $absolutePath): array
    {
        $phpWord = IOFactory::load($absolutePath);
        $lines = [];

        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $text = $this->elementText($element);
                if ($text === '') {
                    continue;
                }
                foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
                    $line = trim($line);
                    if ($line !== '') {
                        $lines[] = $line;
                    }
                }
            }
        }

        return $lines;
    }

    /** Concatenate the text of an element; tables (the legend) are ignored. */
    private function elementText($element): string
    {
        if ($element instanceof Table) {
            return '';
        }

        if (method_exists($element, 'getText')) {
            $text = $element->getText();
            return is_string($text) ? $text : '';
        }

        if ($element instanceof AbstractContainer) {
            $parts = [];
            foreach ($element->getElements() as $child) {
                $parts[] = $this->elementText($child);
            }
            return implode('', $parts);
        }

        return '';
    }

    /**
     * Split the line stream into question blocks.
     *
     * @return array<int, array{lines: array<int,string>, source_number: int|null}>
     */
    private function splitBlocks(array $lines): array
    {
        $blocks = [];
        $current = null;

        foreach ($lines as $line) {
            $sourceNumber = null;
            $isStart = false;

            if (preg_match('/^Q\s*[:.\-#–—]\s*(.*)$/i', $line, $m)) {
                $isStart = true;
                $rest = trim($m[1]);
                if ($rest !== '' && ctype_digit($rest)) {
                    $sourceNumber = (int) $rest;
                }
            } elseif (preg_match('/^Q(?:uestion)?\s+(\d{1,4})\s*[:.\-#–—]?\s*(.*)$/i', $line, $m)) {
                $isStart = true;
                $sourceNumber = (int) $m[1];
            }

            if ($isStart) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['lines' => [], 'source_number' => $sourceNumber];
                continue;
            }

            if ($current !== null) {
                $current['lines'][] = $line;
            }
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    /* ── block parsing ───────────────────────────────────────── */

    private function parseBlock(array $block): ?array
    {
        $draft = [
            'question_text' => '',
            'question_type' => 'multiple_choice',
            'options' => [],
            'answer' => null,
            'explanation' => null,
            'expected_answer' => null,
            'points' => 1,
            'difficulty' => null,
            'bloom_level' => null,
            'instructions' => null,
            'reference' => null,
            'section_title' => null,
            'passage_content' => null,
            'blank_answers' => [],
            'matching' => ['column_a' => [], 'column_b' => [], 'pairs' => []],
            'images' => [],
            'tables' => [],
            'source_number' => $block['source_number'] ?? null,
        ];

        $field = null;
        $section = null; // a | b | matches
        $ignoreInstructionalTail = false;

        foreach ($block['lines'] as $line) {
            if ($ignoreInstructionalTail) {
                continue;
            }

            if (preg_match('/^column\s*a\s*:?\s*$/i', $line)) {
                $section = 'a';
                $field = null;
                continue;
            }
            if (preg_match('/^column\s*b\s*:?\s*$/i', $line)) {
                $section = 'b';
                $field = null;
                continue;
            }
            if (preg_match('/^matches?\s*:?\s*$/i', $line)) {
                $section = 'matches';
                $field = null;
                continue;
            }

            if (preg_match('/^([A-Za-z][A-Za-z _]{0,20})\s*:\s*(.*)$/', $line, $m)) {
                $key = strtolower(trim($m[1]));
                if (array_key_exists($key, self::FIELD_MAP)) {
                    $field = self::FIELD_MAP[$key];
                    $value = trim($m[2]);
                    if ($field === 'question_text') {
                        $draft['question_text'] = $value;
                    } elseif ($field === 'section_title') {
                        $draft['section_title'] = $value !== '' ? $value : null;
                    } elseif ($field === 'passage_content') {
                        $draft['passage_content'] = $value !== '' ? $value : null;
                    } else {
                        $draft[$field] = $value !== '' ? $value : null;
                    }
                    $section = null;
                    continue;
                }
            }

            // Options (only for non-matching sections).
            if ($section === null && preg_match('/^([A-Z])\s*[)\.\-–—]\s*(.+)$/', $line, $m)) {
                $label = strtoupper($m[1]);
                $text = trim($m[2]);
                $isCorrect = false;

                if (preg_match('/\s*\*\s*$/', $text)) {
                    $isCorrect = true;
                    $text = trim(preg_replace('/\s*\*\s*$/', '', $text));
                }
                if (preg_match('/\s*\((correct|true)\)\s*$/i', $text, $cm)) {
                    $isCorrect = true;
                    $text = trim(preg_replace('/\s*\((correct|true)\)\s*$/i', '', $text));
                }

                $draft['options'][] = ['label' => $label, 'text' => $text, 'is_correct' => $isCorrect];
                $field = null;
                continue;
            }

            if ($section === 'a') {
                $item = $this->stripLeadingNumber($line);
                if ($item !== '') {
                    $draft['matching']['column_a'][] = $item;
                }
                continue;
            }

            if ($section === 'b') {
                $item = $this->stripLeadingLetter($line);
                if ($item !== '') {
                    $draft['matching']['column_b'][] = $item;
                }
                continue;
            }

            if ($section === 'matches') {
                if (preg_match('/^(\d{1,3})\s*[-–—:.]\s*([A-Za-z])$/', $line, $m)) {
                    $draft['matching']['pairs'][] = [
                        'left' => (int) $m[1],
                        'right' => strtoupper($m[2]),
                    ];
                }
                continue;
            }

            // Template section headings and their instructions sit between
            // blocks. Do not let them become part of the previous field.
            if ($this->isInstructionalHeading($line)) {
                $field = null;
                $ignoreInstructionalTail = true;
                continue;
            }

            // Continuation of the previous field.
            if ($field !== null && $field !== 'question_type' && $field !== 'points') {
                if ($field === 'question_text') {
                    $draft['question_text'] = trim($draft['question_text'] . ' ' . $line);
                } elseif ($field === 'section_title') {
                    $draft['section_title'] = trim((string) $draft['section_title'] . ' ' . $line);
                } elseif ($field === 'passage_content') {
                    $draft['passage_content'] = trim((string) $draft['passage_content'] . ' ' . $line);
                } else {
                    $draft[$field] = trim((string) $draft[$field] . ' ' . $line);
                }
            }
        }

        if (trim($draft['question_text']) === '' && $draft['matching']['column_a'] === [] && $draft['options'] === []) {
            return null;
        }

        return $draft;
    }

    private function isInstructionalHeading(string $line): bool
    {
        $line = trim($line);

        // Examples: "2. Multiple Choice — ...", "3. True / False",
        // "5. Fill in the Blank", "6. Essay / Short Answer".
        if (preg_match('/^\d{1,3}\.\s*(?:multiple[\s-]*choice|true\s*\/\s*false|matching|fill[\s-]*in[\s-]*the[\s-]*blank|essay|short[\s-]*answer)\b/i', $line)) {
            return true;
        }

        // Standalone template sections that follow the last question block.
        return (bool) preg_match('/^(?:blank\s+template|matching\s+rules|quality\s+audit|how\s+to\s+use\s+this\s+template|common\s+fields|output\s+format)\b/i', $line);
    }

    private function isPlaceholderBlock(array $draft): bool
    {
        $text = trim((string) ($draft['question_text'] ?? ''));
        if ($text === '') {
            return false;
        }

        // Template filler such as "[question text]" / "[option 1]".
        $withoutPlaceholders = trim(preg_replace('/\[[^\]]*\]/', '', $text));

        return $withoutPlaceholders === '';
    }

    /* ── normalisation + validation ──────────────────────────── */

    /**
     * @return array{0: array, 1: array<int, array{code: string, message: string}>}
     */
    private function normalizePayload(array $draft): array
    {
        $taxonomySource = is_array($draft['taxonomy'] ?? null) ? $draft['taxonomy'] : [
            'course' => $draft['course'] ?? null,
            'chapter' => $draft['chapter'] ?? null,
            'topic' => $draft['topic'] ?? null,
        ];
        $taxonomy = $this->taxonomyResolver->resolve($taxonomySource);
        $taxonomyProblems = $taxonomy['problems'] ?? [];
        unset($taxonomy['problems']);

        $type = $this->normalizeType($draft['question_type'] ?? 'multiple_choice');
        $options = [];
        foreach (($draft['options'] ?? []) as $option) {
            if (!is_array($option)) {
                continue;
            }
            $text = trim((string) ($option['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $options[] = [
                'label' => strtoupper((string) ($option['label'] ?? '')) ?: chr(65 + count($options)),
                'text' => $text,
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ];
        }

        $answer = isset($draft['answer']) ? trim((string) $draft['answer']) : '';
        $answer = $answer !== '' ? $answer : null;
        $explanation = isset($draft['explanation']) ? trim((string) $draft['explanation']) : '';
        $explanation = $explanation !== '' ? $explanation : null;

        if ($type === 'true_false') {
            $correct = null;
            if ($answer !== null) {
                $lower = strtolower($answer);
                if (str_starts_with($lower, 't')) {
                    $correct = 'True';
                } elseif (str_starts_with($lower, 'f')) {
                    $correct = 'False';
                }
            }
            if ($correct === null) {
                foreach ($options as $option) {
                    if ($option['is_correct']) {
                        $correct = stripos($option['text'], 'true') === 0 ? 'True' : 'False';
                    }
                }
            }
            $options = [
                ['label' => 'A', 'text' => 'True', 'is_correct' => $correct === 'True'],
                ['label' => 'B', 'text' => 'False', 'is_correct' => $correct === 'False'],
            ];
            $answer = $correct;
        }

        if ($type === 'multiple_choice' && $answer !== null) {
            // Answer may be "B", "A, B, C" or "B (correct)".
            preg_match_all('/\b([A-Z])\b/', strtoupper($answer), $matches);
            $labels = array_values(array_unique($matches[1] ?? []));
            $known = array_column($options, 'label');
            $matched = array_values(array_intersect($labels, $known));
            if ($matched !== []) {
                foreach ($options as &$option) {
                    $option['is_correct'] = in_array($option['label'], $matched, true);
                }
                unset($option);
                $answer = implode(', ', $matched);
            }
        }

        $blankAnswers = [];
        if ($type === 'blank') {
            if ($answer !== null) {
                $blankAnswers = array_values(array_filter(array_map('trim', preg_split('/[|;]/', $answer))));
            }
            // Keep every accepted answer visible during review; collapsing to
            // the first one here would hide the alternatives from the reviewer
            // and from the next revalidation.
            $answer = count($blankAnswers) > 1
                ? implode(' | ', $blankAnswers)
                : ($blankAnswers[0] ?? $answer);
        }

        $matching = [
            'column_a' => array_values(array_filter(array_map('trim', (array) ($draft['matching']['column_a'] ?? [])))),
            'column_b' => array_values(array_filter(array_map('trim', (array) ($draft['matching']['column_b'] ?? [])))),
            'pairs' => [],
        ];
        foreach ((array) ($draft['matching']['pairs'] ?? []) as $pair) {
            if (is_array($pair) && isset($pair['left'], $pair['right'])) {
                $matching['pairs'][] = ['left' => (int) $pair['left'], 'right' => strtoupper((string) $pair['right'])];
            }
        }

        if ($type === 'matching') {
            // Default a one-to-one match when the document omitted "Matches:".
            if ($matching['pairs'] === [] && $matching['column_a'] !== []) {
                foreach (array_keys($matching['column_a']) as $index) {
                    if (isset($matching['column_b'][$index])) {
                        $matching['pairs'][] = ['left' => $index + 1, 'right' => $this->indexToLetter($index)];
                    }
                }
            }
            if ($answer === null) {
                $answer = $this->matchingAnswerMap($matching);
            }
        }

        $points = is_numeric($draft['points'] ?? null) ? (int) $draft['points'] : 1;
        if ($points < 1) {
            $points = 1;
        }

        $difficulty = isset($draft['difficulty']) ? strtolower(trim((string) $draft['difficulty'])) : '';
        if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $difficulty = null;
        }

        $bloom = isset($draft['bloom_level']) ? strtolower(trim((string) $draft['bloom_level'])) : '';
        if (!in_array($bloom, ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'], true)) {
            $bloom = null;
        }

        $sectionTitle = '';
        if (is_array($draft['section'] ?? null)) {
            $sectionTitle = trim((string) ($draft['section']['title'] ?? ''));
        }
        if ($sectionTitle === '' && isset($draft['section_title'])) {
            $sectionTitle = trim((string) $draft['section_title']);
        }

        $passageMeta = is_array($draft['passage'] ?? null) ? $draft['passage'] : [];
        $passageContent = isset($passageMeta['content']) ? trim((string) $passageMeta['content']) : '';
        if ($passageContent === '' && isset($draft['passage_content'])) {
            $passageContent = trim((string) $draft['passage_content']);
        }

        $payload = [
            'position' => $draft['position'] ?? 0,
            'source_number' => $draft['source_number'] ?? null,
            'reference' => $draft['reference'] ?? null,
            'question_type' => $type,
            'question_text' => trim((string) ($draft['question_text'] ?? '')),
            'options' => $options,
            'answer' => $answer,
            'blank_answers' => $blankAnswers,
            'explanation' => $explanation,
            'expected_answer' => $draft['expected_answer'] ?? ($type === 'essay' ? ($answer ?: $explanation) : null),
            'points' => $points,
            'difficulty' => $difficulty,
            'bloom_level' => $bloom,
            'instructions' => $draft['instructions'] ?? null,
            'section' => $sectionTitle !== '' ? ['title' => $sectionTitle] : null,
            'passage' => $passageContent !== '' ? [
                'key' => $passageMeta['key'] ?? ('passage-' . ($draft['position'] ?? 0)),
                'title' => $passageMeta['title'] ?? null,
                'instruction' => $passageMeta['instruction'] ?? null,
                'content' => $passageContent,
                'images' => is_array($passageMeta['images'] ?? null) ? $passageMeta['images'] : [],
                'confirmed' => true,
            ] : null,
            'matching' => $type === 'matching' ? $matching : null,
            'images' => is_array($draft['images'] ?? null) ? $draft['images'] : [],
            'tables' => [],
            'taxonomy' => $taxonomy,
        ];

        // The backend requires question text; matching blocks carry their prompt
        // on the Column A/B board, so use the canonical fallback there.
        if ($payload['question_text'] === '') {
            if ($type === 'matching') {
                $payload['question_text'] = 'Match each item in Column A with the correct option in Column B.';
            }
        }

        if ($type === 'essay') {
            $payload['options'] = [];
            $payload['matching'] = null;
        }

        return [$payload, $taxonomyProblems];
    }

    /**
     * @return array<int, array{code: string, message: string}>
     */
    private function problems(array $payload): array
    {
        $problems = [];
        $type = $payload['question_type'];
        $text = trim((string) $payload['question_text']);

        if (!in_array($type, self::TYPES, true)) {
            $problems[] = $this->problem('unsupported_type', 'The question type is not supported.');
        }

        if ($text === '') {
            $problems[] = $this->problem('missing_question_text', 'The question text is missing.');
        }

        if ((int) $payload['points'] < 1) {
            $problems[] = $this->problem('invalid_points', 'Points must be at least 1.');
        }

        if ($type === 'multiple_choice') {
            if (count($payload['options']) < 2) {
                $problems[] = $this->problem('too_few_options', 'Multiple-choice questions need at least two options.');
            }
            $correct = count(array_filter($payload['options'], fn ($o) => $o['is_correct']));
            if ($correct === 0) {
                $problems[] = $this->problem('no_correct_answer', 'No option is marked as correct.');
            }
        } elseif ($type === 'true_false') {
            $correct = count(array_filter($payload['options'], fn ($o) => $o['is_correct']));
            if ($correct !== 1) {
                $problems[] = $this->problem('missing_answer', 'Choose whether the statement is True or False.');
            }
        } elseif ($type === 'blank') {
            if (trim((string) ($payload['answer'] ?? '')) === '') {
                $problems[] = $this->problem('missing_answer', 'The expected blank answer is missing.');
            } elseif (count($payload['blank_answers'] ?? []) > 1) {
                $alternatives = $payload['blank_answers'];
                $problems[] = $this->problem(
                    'multiple_blank_answers',
                    sprintf(
                        'Blank questions store one accepted answer, but the document lists %d (%s). Keep one answer or split the alternatives into separate questions.',
                        count($alternatives),
                        implode(', ', array_map(fn ($value) => '"' . $value . '"', $alternatives))
                    )
                );
            }
        } elseif ($type === 'matching') {
            $matching = $payload['matching'] ?? ['column_a' => [], 'column_b' => []];
            if (count($matching['column_a']) < 2 || count($matching['column_b']) < 2) {
                $problems[] = $this->problem('matching_incomplete', 'Matching questions need at least two items in Column A and Column B.');
            } elseif (count($matching['pairs']) < count($matching['column_a'])) {
                $problems[] = $this->problem('matching_incomplete', 'Every Column A item needs a match from Column B.');
            } else {
                $letters = [];
                foreach ($matching['column_b'] as $index => $_) {
                    $letters[$this->indexToLetter($index)] = true;
                }
                foreach ($matching['pairs'] as $pair) {
                    $inRange = $pair['left'] >= 1 && $pair['left'] <= count($matching['column_a']);
                    if (!$inRange || !isset($letters[$pair['right']])) {
                        $problems[] = $this->problem('matching_invalid', 'A matching pair points to an item that does not exist.');
                        break;
                    }
                }
            }

            // Column B may legitimately contain distractors, but the persist
            // model has room only for the matched pairs. Never let the extra
            // choices disappear without telling the reviewer.
            $used = [];
            foreach ($matching['pairs'] as $pair) {
                $used[(string) $pair['right']] = true;
            }
            $unused = [];
            foreach ($matching['column_b'] as $index => $_) {
                $letter = $this->indexToLetter($index);
                if (! isset($used[$letter])) {
                    $unused[] = $letter;
                }
            }
            if ($matching['pairs'] !== [] && $unused !== []) {
                $count = count($unused);
                $problems[] = $this->problem(
                    'matching_unused_options',
                    sprintf(
                        'Column B has %d unused choice%s (%s). The importer stores only matched pairs, so %s would be lost; add matching Column A items and Matches for %s, or remove %s from Column B.',
                        $count,
                        $count === 1 ? '' : 's',
                        implode(', ', $unused),
                        $count === 1 ? 'it' : 'them',
                        $count === 1 ? 'it' : 'them',
                        $count === 1 ? 'it' : 'them'
                    )
                );
            }
        }

        return $problems;
    }

    private function problem(string $code, string $message): array
    {
        return ['code' => $code, 'message' => $message];
    }

    private function normalizeType(string $raw): string
    {
        $value = strtolower(trim($raw));
        $value = str_replace(['-', ' '], '_', $value);

        return match (true) {
            in_array($value, ['mcq', 'mc', 'multiple', 'single_choice', 'multi_choice', 'multiple_choices'], true) => 'multiple_choice',
            in_array($value, ['tf', 'truefalse', 't_f', 'true_or_false'], true) => 'true_false',
            in_array($value, ['fill_in_the_blank', 'fill_in_blank', 'fill_in_the_blanks', 'fill_blank', 'blank'], true) => 'blank',
            in_array($value, ['short_answer', 'shortanswer', 'text', 'essay_question'], true) => 'essay',
            in_array($value, self::TYPES, true) => $value,
            default => 'multiple_choice',
        };
    }

    private function indexToLetter(int $index): string
    {
        return chr(65 + ($index % 26));
    }

    private function matchingAnswerMap(array $matching): ?string
    {
        $map = [];
        foreach ($matching['pairs'] as $pair) {
            $left = $matching['column_a'][$pair['left'] - 1] ?? null;
            $rightIndex = ord($pair['right']) - 65;
            $right = $matching['column_b'][$rightIndex] ?? null;
            if ($left !== null && $right !== null) {
                $map[$left] = $right;
            }
        }

        return $map === [] ? null : json_encode($map, JSON_UNESCAPED_UNICODE);
    }

    private function stripLeadingNumber(string $line): string
    {
        return trim(preg_replace('/^\d{1,3}\s*[.)\-–—:]\s*/', '', $line));
    }

    private function stripLeadingLetter(string $line): string
    {
        return trim(preg_replace('/^[A-Za-z]\s*[.)\-–—:]\s*/', '', $line));
    }
}
