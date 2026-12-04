<?php

namespace App\Services\Exam;

/**
 * Result of ExamAccessService::decide() for one request + one exam.
 *
 * The decision is the single source of truth every question-delivering
 * endpoint uses to (a) allow/deny the request and (b) cap the question list.
 * Questions outside the allowed window are never returned, so a locked
 * question can never leak `answer`, `is_correct` or `explanation`.
 */
final class ExamAccessDecision
{
    /** Unlimited access to every question of the exam. */
    public const UNLIMITED = -1;

    public function __construct(
        public readonly bool $allowed,
        public readonly ?int $examId = null,
        public readonly ?string $code = null,
        public readonly ?string $message = null,
        public readonly bool $guest = false,
        public readonly ?string $guestId = null,
        /** Distinct questions the guest may still open across every exam. */
        public readonly int $guestRemaining = 0,
        /** -1 = unlimited, N = at most N questions of THIS exam may be served. */
        public readonly int $questionLimit = self::UNLIMITED,
        /** Capped because the student is not Premium (premium exam, eligible department). */
        public readonly bool $premiumPreview = false,
        /** Capped by the guest's total free budget. */
        public readonly bool $guestLimited = false,
        /** Denial means "sign in / register" (guest budget exhausted). */
        public readonly bool $requiresAuth = false,
    ) {
    }

    public static function allow(
        int $questionLimit = self::UNLIMITED,
        bool $premiumPreview = false,
        bool $guest = false,
        ?string $guestId = null,
        int $guestRemaining = 0,
        bool $guestLimited = false,
        ?int $examId = null,
    ): self {
        return new self(
            allowed: true,
            examId: $examId,
            guest: $guest,
            guestId: $guestId,
            guestRemaining: $guestRemaining,
            questionLimit: $questionLimit,
            premiumPreview: $premiumPreview,
            guestLimited: $guestLimited || ($guest && $questionLimit !== self::UNLIMITED),
        );
    }

    public static function deny(
        string $code,
        string $message,
        bool $requiresAuth = false,
        bool $guest = false,
        ?string $guestId = null,
        ?int $examId = null,
    ): self {
        return new self(
            allowed: false,
            examId: $examId,
            code: $code,
            message: $message,
            guest: $guest,
            guestId: $guestId,
            requiresAuth: $requiresAuth,
        );
    }

    public function forExam(int $examId): self
    {
        return new self(
            allowed: $this->allowed,
            examId: $examId,
            code: $this->code,
            message: $this->message,
            guest: $this->guest,
            guestId: $this->guestId,
            guestRemaining: $this->guestRemaining,
            questionLimit: $this->questionLimit,
            premiumPreview: $this->premiumPreview,
            guestLimited: $this->guestLimited,
            requiresAuth: $this->requiresAuth,
        );
    }

    public function limited(): bool
    {
        return $this->allowed && $this->questionLimit >= 0 && $this->questionLimit !== self::UNLIMITED;
    }

    /**
     * The `limit_info` payload the frontend already understands
     * (has_limit / question_limit / total_questions / showing_questions),
     * extended with the lock reason so the UI shows the matching CTA.
     *
     * @param  int  $served  how many questions are actually returned
     * @param  int  $total  total questions the exam holds
     */
    public function limitInfo(int $served, int $total): array
    {
        $lock = null;
        if ($this->guestLimited) {
            $lock = 'guest';
        } elseif ($this->premiumPreview) {
            $lock = 'premium';
        }

        $message = match ($lock) {
            'guest' => "Showing {$served} of {$total} questions. Register or log in to access all questions.",
            'premium' => "Showing {$served} of {$total} questions. Upgrade to Premium to access all questions.",
            default => 'You have full access to all questions.',
        };

        return [
            'question_limit' => $lock ? $served : $total,
            'total_questions' => $total,
            'showing_questions' => $served,
            'has_limit' => $lock !== null,
            'lock' => $lock,
            'requires_auth' => $this->guestLimited,
            'requires_upgrade' => $this->premiumPreview,
            'guest_remaining' => $this->guest ? $this->guestRemaining : null,
            'message' => $message,
        ];
    }

    /** Body of the 403 the middleware answers for a denied request. */
    public function denialPayload(): array
    {
        return [
            'success' => false,
            'message' => $this->message,
            'code' => $this->code,
            'error_code' => $this->code,
            'requires_auth' => $this->requiresAuth,
        ];
    }
}
