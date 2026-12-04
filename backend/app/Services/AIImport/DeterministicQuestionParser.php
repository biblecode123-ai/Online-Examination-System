<?php

namespace App\Services\AIImport;

/**
 * Deterministic PDF question parser — no AI required.
 *
 * Recognizes the common exam-paper layouts:
 *
 *   Questions:   1. / 1) / 01. / Q1. — multi-line supported
 *   Options:     A. A) a) a- A: (2..8 options, order preserved)
 *   Answers:     "Answer: B", "Ans = b", "37. B", "37) B" (inline or
 *                in a separate answer-key section)
 *   Explanations: "Explanation:" / "Solution:" / "Rationale:" (multi-line)
 *
 * Everything is plain regex + state machine: the same input always
 * produces the same output, and the parser never invents content.
 * Anything it cannot confidently classify stays out of the output.
 */
class DeterministicQuestionParser
{
    /** Question start: "12." / "12)" / "012." / "Q12." / "Q12)" at line start */
    private const RE_QUESTION = '/^(?:Q\s*)?(\d{1,3})[\.\)]\s+/u';

    /** Option start: "A." / "A)" / "a)" / "a-" / "A:" (allow leading whitespace) */
    private const RE_OPTION = '/^(?P<label>[A-Ha-h])[\.\)\-:]\s*/u';

    /** Inline answer: "Answer: B", "Ans = b", "Correct Answer: C", "Answer- B" */
    private const RE_ANSWER_INLINE = '/^(?:correct\s+)?(?:answer|ans|key)\s*[:\=\-]\s*\(?\s*([A-Ha-h])\s*\)?\.?\s*$/iu';

    /** Numbered answer key line: "37. B" / "37) B" / "37 - B" / "37: B" (sometimes several per line) */
    private const RE_ANSWER_KEY = '/(?:^|[\s\|,;])(\d{1,3})\s*[\.\)\-\:]\s*\(?\s*([A-Ha-h])\s*\)?(?=$|[\s\|,;])/u';

    /** Explanation marker line */
    private const RE_EXPLANATION = '/^(?:explanation|solution|rationale|why)\s*[:\-]?\s*$/iu';

    /** Explanation marker with inline content: "Explanation: Because ..." */
    private const RE_EXPLANATION_INLINE = '/^(?:explanation|solution|rationale|why)\s*[:\-]\s*(.+)$/iu';

    /**
     * Parse per-page extracted text into structured questions.
     *
     * @param array<int|string, string> $pageTexts map of pageNumber => text
     * @return array<int, array> list of parsed question arrays
     */
    public function parsePages(array $pageTexts): array
    {
        $questions = [];
        $answerKey = [];   // questionNumber => letter (from separate key sections)
        $current = null;

        $flush = function () use (&$current, &$questions) {
            if ($current !== null) {
                $questions[] = $current;
                $current = null;
            }
        };

        foreach ($pageTexts as $pageNum => $pageText) {
            // A page that looks like a pure answer key contributes to the key map
            // and closes any open question (key pages separate question sections).
            if ($this->looksLikeAnswerKeyPage($pageText)) {
                $flush();
                foreach ($this->extractAnswerKey($pageText) as $num => $letter) {
                    $answerKey[$num] = $letter;
                }
                continue;
            }

            foreach (preg_split('/\r\n|\r|\n/', $pageText) as $line) {
                $line = rtrim($line);
                $trimmed = trim($line);

                if ($trimmed === '') {
                    continue; // blank lines never break a question (multi-line support)
                }

                // 1) Answer line (inline with question)
                if (preg_match(self::RE_ANSWER_INLINE, $trimmed, $m)) {
                    if ($current !== null) {
                        $current['answer_letter'] = strtoupper($m[1]);
                        $current['answer_source'] = 'extracted';
                    }
                    continue;
                }

                // 2) Explanation marker
                if (preg_match(self::RE_EXPLANATION, $trimmed)) {
                    if ($current !== null) {
                        $current['in_explanation'] = true;
                    }
                    continue;
                }
                if (preg_match(self::RE_EXPLANATION_INLINE, $trimmed, $m) && $current !== null && empty($current['in_options'])) {
                    $current['explanation'] = $m[1];
                    $current['explanation_source'] = 'extracted';
                    $current['in_explanation'] = true;
                    continue;
                }

                // 3) Answer-key lines: "37. B" alone, or several pairs on one line
                //    like "1. C   2. C   3. B   4. B   5. A"
                if (preg_match('/^(?:Q\s*)?\d{1,3}[\.\)]\s*[A-Ha-h]\)?\.?(?:\s+\d{1,3}[\.\)]\s*[A-Ha-h]\)?\.?)*\s*$/', $trimmed, $km)) {
                    if (preg_match_all('/(\d{1,3})[\.\)]\s*([A-Ha-h])\)?\.?/', $trimmed, $pairs, PREG_SET_ORDER)) {
                        foreach ($pairs as $p) {
                            $answerKey[(int) $p[1]] = strtoupper($p[2]);
                        }
                    }
                    continue;
                }

                // 4) New question?
                if (preg_match(self::RE_QUESTION, $trimmed, $m)) {
                    $rest = trim(preg_replace(self::RE_QUESTION, '', $trimmed, 1));

                    $flush();
                    $current = [
                        'source_page' => (int) $pageNum,
                        'source_question_number' => (int) $m[1],
                        'question_text' => $rest,
                        'options' => [],
                        'answer_letter' => null,
                        'answer_source' => null,
                        'explanation' => null,
                        'explanation_source' => null,
                        'in_options' => false,
                        'in_explanation' => false,
                    ];
                    continue;
                }

                // 5) New option?
                if (preg_match(self::RE_OPTION, $trimmed, $m)) {
                    if ($current !== null && !$current['in_explanation'] && count($current['options']) < 8) {
                        $label = strtoupper($m['label']);
                        $text = trim(preg_replace(self::RE_OPTION, '', $trimmed, 1));

                        // Only accept labels in strict A,B,C,D... order to avoid
                        // option-like text inside question/explanation bodies.
                        $expected = chr(ord('A') + count($current['options']));
                        if ($label === $expected) {
                            $current['options'][] = ['text' => $text, 'is_correct' => false];
                            $current['in_options'] = true;
                            continue;
                        }
                    }
                    // fall through: treat as continuation text
                }

                // 6) Continuation line
                if ($current !== null) {
                    if (!empty($current['in_explanation'])) {
                        $current['explanation'] = trim(($current['explanation'] ?? '') . ' ' . $trimmed);
                    } elseif (!empty($current['in_options']) && !empty($current['options'])) {
                        $last = count($current['options']) - 1;
                        $current['options'][$last]['text'] = trim($current['options'][$last]['text'] . ' ' . $trimmed);
                    } else {
                        $current['question_text'] = trim($current['question_text'] . ' ' . $trimmed);
                    }
                }
            }
        }
        $flush();

        // Apply the collected answer key to questions without inline answers
        foreach ($questions as &$q) {
            if ($q['answer_letter'] === null && isset($answerKey[$q['source_question_number']])) {
                $q['answer_letter'] = $answerKey[$q['source_question_number']];
                $q['answer_source'] = 'extracted';
            }
            // Mark the correct option from the letter
            if ($q['answer_letter'] !== null) {
                $idx = ord($q['answer_letter']) - ord('A');
                if (isset($q['options'][$idx])) {
                    $q['options'][$idx]['is_correct'] = true;
                }
            }
            unset($q['in_options'], $q['in_explanation']);
        }

        return $questions;
    }

    /**
     * Convenience wrapper for single-text parsing (tests, TXT files).
     *
     * @return array<int, array>
     */
    public function parseText(string $text): array
    {
        return $this->parsePages([1 => $text]);
    }

    /**
     * Detect whether a page is (mostly) an answer key, e.g. a trailing
     * page of "1. B  2. D  3. A ..." with no prose.
     */
    private function looksLikeAnswerKeyPage(string $pageText): bool
    {
        $keyLines = 0;
        $otherLines = 0;
        foreach (preg_split('/\r\n|\r|\n/', $pageText) as $line) {
            $t = trim($line);
            if ($t === '') continue;
            if (preg_match(self::RE_ANSWER_KEY, $t)) {
                $keyLines++;
            } elseif (preg_match(self::RE_QUESTION, $t) && preg_match('/^\s*(?:Q\s*)?\d{1,3}[\.\)]\s*[A-Ha-h]\)?\.?\s*$/', $t)) {
                $keyLines++; // "37. B" alone on a line
            } else {
                $otherLines++;
            }
        }
        return $keyLines >= 3 && $keyLines >= $otherLines * 2;
    }

    /**
     * Extract all "number -> letter" pairs from an answer-key page.
     *
     * @return array<int, string> questionNumber => uppercase letter
     */
    private function extractAnswerKey(string $pageText): array
    {
        $key = [];
        if (preg_match_all(self::RE_ANSWER_KEY, $pageText, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $key[(int) $m[1]] = strtoupper($m[2]);
            }
        }
        return $key;
    }
}
