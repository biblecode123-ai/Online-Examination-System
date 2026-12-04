<?php

namespace App\Services;

/**
 * Thrown when a student asks for an AI explanation for a question that belongs
 * to an exam where they hold an active (non-study) attempt. Answer keys and
 * AI teaching content must not be farmable mid-exam.
 */
class AIExplanationForbiddenException extends \RuntimeException
{
    public function __construct(public readonly int $attemptId, public readonly int $examId)
    {
        parent::__construct('AI explanations are unavailable while an exam attempt is in progress.');
    }
}
