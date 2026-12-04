<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\GuestUsage;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\PremiumEligibilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Ofijan exam access control — the ONE place that answers:
 *
 *   1. may this requester open this exam's questions at all?
 *   2. how many of them may be served?
 *
 * Rules (all computed at runtime — no hardcoded departments, exams, counts or
 * entitlements):
 *
 *   GUEST                     → at most `services.exam_access.guest_question_limit`
 *                               (default 10) DISTINCT questions in TOTAL across
 *                               every exam; after that → GUEST_LIMIT_REACHED.
 *   STUDENT, free exam        → every question.
 *   STUDENT, premium exam,
 *     department < threshold  → every question (Premium does not exist in that
 *                               department yet — nothing is paywalled).
 *   STUDENT, premium exam,
 *     department ≥ threshold,
 *     no subscription         → first `services.exam_access.premium_preview_limit`
 *                               (default 10) questions; 11+ are locked.
 *   STUDENT, premium exam,
 *     department ≥ threshold,
 *     Premium/Tutorial        → every question.
 *   OTHER DEPARTMENT          → denied (DEPARTMENT_MISMATCH), never served.
 *   STAFF                     → unrestricted.
 *
 * Questions outside the allowed window are simply never returned, so a locked
 * question can never leak `answer`, `is_correct` or `explanation`.
 *
 * Enforcement lives in the `exam.access` middleware (route level) and in the
 * question endpoints themselves (payload level); attempt start/submit consult
 * the same decision so a direct API call cannot bypass it.
 */
class ExamAccessService
{
    /** Request attribute the middleware stores the decision under. */
    public const REQUEST_ATTR = 'exam_access_decision';

    /** Cookie identifying a guest across requests (refresh, other exams, URLs). */
    public const GUEST_COOKIE = 'ofijan_guest_id';

    /** Total questions a guest may open across every exam. */
    public static function guestQuestionLimit(): int
    {
        return max(0, (int) config('services.exam_access.guest_question_limit', 10));
    }

    /* ── guest identity: signed cookies + device continuity ─────────── */

    /**
     * Sign a server-issued guest id so the cookie can never be forged.
     * Format: `{uuid}.{hmac_sha256(uuid, APP_KEY)}`.
     */
    public static function signGuestId(string $guestId): string
    {
        return $guestId . '.' . hash_hmac('sha256', $guestId, (string) config('app.key'));
    }

    /**
     * Resolve a client-supplied cookie to a TRUSTED guest id, or null.
     *
     *  - `uuid.hmac` with a valid signature → server-issued id (trusted).
     *  - Bare legacy value → honoured only when the server itself created
     *    that row (an unverifiable string never keys a budget otherwise).
     *  - Anything else (fabricated / tampered) → null: the requester falls
     *    through to device-continuity resolution below and can never mint
     *    a fresh budget by inventing ids.
     */
    public static function verifyGuestCookie(?string $raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (! str_contains($raw, '.')) {
            // Legacy bare guest id: honour only rows WE issued.
            return GuestUsage::where('guest_id', $raw)->exists() ? $raw : null;
        }

        [$id, $signature] = explode('.', $raw, 2);
        if ($id === '' || $signature === '') {
            return null;
        }

        $expected = hash_hmac('sha256', $id, (string) config('app.key'));

        return hash_equals($expected, $signature) ? $id : null;
    }

    /**
     * Device fingerprint used to CONTINUE a budget when the cookie is absent
     * or fabricated: IP + User-Agent. Users behind a campus NAT share an IP
     * but present their own device's User-Agent (and, once issued, hold their
     * own signed cookie), so they keep independent budgets — only the same
     * device dropping/rotating its cookie chains back to its own budget.
     */
    protected static function deviceFingerprint(): ?string
    {
        $request = function_exists('request') ? request() : null;
        $ip = $request?->ip();
        $userAgent = $request?->userAgent();

        if ($ip === null && $userAgent === null) {
            return null; // no HTTP context (console/queue) — no continuity
        }

        return hash('sha256', ($ip ?? '') . '|' . ($userAgent ?? ''));
    }

    /**
     * Resolve the guest_usage row a request may use — never keyed by a raw
     * client-supplied string:
     *
     *  1. Trusted (verified) cookie id → its own budget row.
     *  2. No/forged cookie → the most recent budget from the SAME DEVICE
     *     (fingerprint) inside `guest_fingerprint_window_minutes`, so a
     *     cookie-rotating client continues the budget it already spent
     *     instead of minting a new one.
     *  3. Genuinely new device → mint a fresh uuid, bounded by the per-IP
     *     hourly quota on NEW budgets (backstop against User-Agent rotation;
     *     0 disables). Signed-cookie holders never consume the quota, so a
     *     busy campus NAT is unaffected.
     *
     * Returns null only when the mint quota is exhausted (caller denies).
     *
     * @throws \Throwable when guest_usage is unavailable (caller fail-safes).
     */
    protected static function resolveGuestUsage(?string $verifiedId): ?GuestUsage
    {
        $ip = function_exists('request') ? request()?->ip() : null;

        // 1. Server-issued id: its budget (created only when the server signed it).
        if ($verifiedId !== null) {
            return self::guestUsage($verifiedId, self::deviceFingerprint(), $ip);
        }

        // 2. Same device, recent budget → continue it (anti-rotation).
        $fingerprint = self::deviceFingerprint();
        $window = max(0, (int) config('services.exam_access.guest_fingerprint_window_minutes', 60));
        if ($fingerprint !== null && $window > 0) {
            $recent = GuestUsage::where('fingerprint', $fingerprint)
                ->where('updated_at', '>=', now()->subMinutes($window))
                ->orderByDesc('updated_at')
                ->first();

            if ($recent !== null) {
                return $recent;
            }
        }

        // 3. Brand-new device budget — per-IP mint quota backstop.
        $quota = max(0, (int) config('services.exam_access.guest_budgets_per_ip_per_hour', 30));
        if ($quota > 0 && $ip !== null) {
            $minted = GuestUsage::where('ip_address', $ip)
                ->where('created_at', '>=', now()->subHour())
                ->count();

            if ($minted >= $quota) {
                return null;
            }
        }

        return self::guestUsage((string) Str::uuid(), $fingerprint, $ip);
    }

    /** Questions a non-Premium student may open on a Premium exam (eligible department). */
    public static function premiumPreviewLimit(): int
    {
        return max(0, (int) config('services.exam_access.premium_preview_limit', 10));
    }

    /**
     * Is this exam behind the Premium wall?
     * `audience = premium` OR the legacy `is_premium` flag (both spell the
     * same product rule; see Exam::booted()).
     */
    public static function isPremiumContent(Exam $exam): bool
    {
        return ($exam->audience ?? 'public') === 'premium' || (bool) $exam->is_premium;
    }

    /**
     * Quiz and gaming exams keep their pre-existing hard Premium gate: they
     * are a Premium-only product surface, not a "first 10 free" preview.
     */
    public static function requiresHardPremium(Exam $exam): bool
    {
        if ($exam->category && in_array($exam->category->slug, ['quiz', 'daily-quiz'], true)) {
            return true;
        }

        return method_exists($exam, 'isGaming') && $exam->isGaming();
    }

    /* ── decisions ─────────────────────────────────────────────────────── */

    /**
     * Decision for the current request (uses the middleware's cached copy
     * when present so the guest row is read once per request).
     */
    public static function decide(Request $request, Exam $exam): ExamAccessDecision
    {
        $cached = $request->attributes->get(self::REQUEST_ATTR);
        if ($cached instanceof ExamAccessDecision && $cached->examId === $exam->id) {
            return $cached;
        }

        $user = $request->user('sanctum') ?? $request->user();

        if ($user) {
            $decision = self::decideFor($user, $exam);
        } else {
            // Cookie values are attacker-controlled: never let a non-string
            // (e.g. `ofijan_guest_id[]=x`) reach the identity resolver.
            $raw = $request->cookie(self::GUEST_COOKIE);
            $decision = self::decideForGuest(is_string($raw) ? $raw : null, $exam);
        }

        $decision = $decision->forExam($exam->id);
        $request->attributes->set(self::REQUEST_ATTR, $decision);

        return $decision;
    }

    /** Decision stored by the `exam.access` middleware (or null when ungated). */
    public static function decision(Request $request): ?ExamAccessDecision
    {
        $decision = $request->attributes->get(self::REQUEST_ATTR);

        return $decision instanceof ExamAccessDecision ? $decision : null;
    }

    /**
     * Rules for a signed-in requester (null user = guest, handled separately
     * because guests need their own budget identity).
     */
    public static function decideFor(?User $user, Exam $exam): ExamAccessDecision
    {
        if (! $user) {
            return self::decideForGuest(null);
        }

        // Staff manage every department's content.
        if (EntitlementService::isStaff($user)) {
            return ExamAccessDecision::allow();
        }

        // ── 1./2. Department: own department only (and a student must have one).
        if ($exam->department_id) {
            if (! $user->department_id) {
                return ExamAccessDecision::deny(
                    'DEPARTMENT_REQUIRED',
                    'Select your department before accessing department-specific content.'
                );
            }

            if ((int) $user->department_id !== (int) $exam->department_id) {
                return ExamAccessDecision::deny(
                    'DEPARTMENT_MISMATCH',
                    'This content is for another department.'
                );
            }
        }

        // ── 3. Audiences that are NOT the plain Premium rule (tutorial /
        // explicitly assigned) keep their entitlement check untouched.
        $audience = $exam->audience ?? 'public';
        if (in_array($audience, ['tutorial', 'specific'], true)
            && ! EntitlementService::canAccess($user, $audience, $exam)) {
            return ExamAccessDecision::deny(
                'INSUFFICIENT_ENTITLEMENT',
                'You do not have the required subscription plan to access this content.'
            );
        }

        // ── 4./5. Quiz + gaming exams stay Premium-only (existing product rule).
        if (self::requiresHardPremium($exam) && ! $user->isPremium() && ! $user->isTutorial()) {
            return ExamAccessDecision::deny(
                'INSUFFICIENT_ENTITLEMENT',
                'This exam requires a premium subscription. Please upgrade to access.'
            );
        }

        // ── 6. Free exams → full access, no Premium question asked.
        if (! self::isPremiumContent($exam)) {
            return ExamAccessDecision::allow();
        }

        // Premium content from here on.

        if ($user->isPremium() || $user->isTutorial()) {
            return ExamAccessDecision::allow();
        }

        // A student without a department cannot be evaluated against the
        // threshold — DEPARTMENT_REQUIRED owns department-specific content,
        // general premium content keeps the entitlement answer.
        if (! $user->department_id) {
            return ExamAccessDecision::deny(
                'INSUFFICIENT_ENTITLEMENT',
                'This feature requires an active premium subscription'
            );
        }

        // ── 7. Department below the threshold: Premium does not exist there,
        // so nothing is paywalled and no upgrade is ever demanded.
        if (! PremiumEligibilityService::isEligible((int) $user->department_id)) {
            return ExamAccessDecision::allow();
        }

        // ── 8. Eligible department + no subscription → first N questions only.
        return ExamAccessDecision::allow(
            questionLimit: self::premiumPreviewLimit(),
            premiumPreview: true,
        );
    }

    /**
     * Guest rules: at most `guestQuestionLimit()` distinct questions in TOTAL,
     * tracked in the `guest_usage` row keyed by the signed guest cookie, so a
     * refresh, another exam, another URL or a hand-made API call all share the
     * same budget.
     *
     * Once the budget is spent the guest may still RE-READ the questions they
     * already unlocked on this exam (a refresh, a mode switch or the answer
     * mirror must not lock them out mid-question), but every request that
     * would hand out a question they have never seen is refused with
     * GUEST_LIMIT_REACHED — i.e. past question 10 they need Login/Register.
     */
    public static function decideForGuest(?string $guestId, ?Exam $exam = null): ExamAccessDecision
    {
        $limit = self::guestQuestionLimit();

        try {
            // The budget is NEVER keyed by the raw client string: only a
            // verified (server-signed) cookie id — or device-continuity
            // resolution when the cookie is absent/fabricated — decides which
            // budget this request belongs to. See resolveGuestUsage().
            $usage = self::resolveGuestUsage(self::verifyGuestCookie($guestId));

            if ($usage === null) {
                // Per-IP mint quota exhausted (cookie/UA-rotation backstop).
                return ExamAccessDecision::deny(
                    'GUEST_LIMIT_REACHED',
                    'You have reached the free 10-question limit. Please register or log in to continue.',
                    requiresAuth: true,
                    guest: true,
                );
            }

            $guestId = (string) $usage->guest_id;
            $seen = self::seenQuestionIds($usage);
            $remaining = max(0, $limit - count($seen));
        } catch (Throwable $e) {
            // Tracking unavailable (table missing) — fail safe by keeping the
            // per-request cap instead of serving an unbounded list.
            Log::warning('Exam guest usage tracking unavailable: '.$e->getMessage());

            // Mint a fresh id here: echoing an unverified client string into a
            // signed cookie would manufacture a trusted id from attacker input.
            return ExamAccessDecision::allow(
                questionLimit: $limit,
                guestLimited: true,
                guest: true,
                guestId: (string) Str::uuid(),
                guestRemaining: $limit,
            );
        }

        if ($remaining <= 0) {
            // Budget spent: re-serving what this guest already unlocked is
            // not a bypass (no NEW question is handed out) — anything else
            // requires Login/Register.
            $unlockedHere = $exam
                ? array_values(array_intersect($seen, self::orderedQuestionIds($exam)))
                : [];

            if ($unlockedHere === []) {
                return ExamAccessDecision::deny(
                    'GUEST_LIMIT_REACHED',
                    'You have reached the free 10-question limit. Please register or log in to continue.',
                    requiresAuth: true,
                    guest: true,
                    guestId: $guestId,
                );
            }

            return ExamAccessDecision::allow(
                questionLimit: count($unlockedHere),
                guestLimited: true,
                guest: true,
                guestId: $guestId,
                guestRemaining: 0,
            );
        }

        return ExamAccessDecision::allow(
            questionLimit: $remaining,
            guestLimited: true,
            guest: true,
            guestId: $guestId,
            guestRemaining: $remaining,
        );
    }

    /* ── question lists ────────────────────────────────────────────────── */

    /**
     * The exam's canonical (pivot-ordered) question ids — the same ordering
     * every endpoint and the attempt subset use.
     *
     * @return array<int, int>
     */
    public static function orderedQuestionIds(Exam $exam): array
    {
        $pivot = DB::table('exam_questions')
            ->where('exam_id', $exam->id)
            ->orderBy('order_number')
            ->orderBy('id')
            ->pluck('question_id');

        if ($pivot->isNotEmpty()) {
            return $pivot->map(fn ($id) => (int) $id)->values()->all();
        }

        return $exam->questions()->orderBy('questions.id')->pluck('questions.id')
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Reduce an ordered question id list to what this decision allows.
     * Guests get the union of "questions they have already seen" plus the
     * first `remaining` new ones, so a refresh re-serves the same questions
     * while a new exam consumes the rest of the same total budget.
     *
     * @param  array<int, int>  $orderedQuestionIds
     * @return array<int, int>
     */
    public static function restrict(?ExamAccessDecision $decision, array $orderedQuestionIds): array
    {
        if ($decision === null || ! $decision->allowed) {
            return [];
        }

        if (! $decision->limited()) {
            return array_values($orderedQuestionIds);
        }

        if (! $decision->guestLimited) {
            return array_slice($orderedQuestionIds, 0, max(0, $decision->questionLimit), true);
        }

        return self::restrictGuest($decision, $orderedQuestionIds);
    }

    /**
     * @param  array<int, int>  $orderedQuestionIds
     * @return array<int, int>
     */
    private static function restrictGuest(ExamAccessDecision $decision, array $orderedQuestionIds): array
    {
        $limit = self::guestQuestionLimit();

        try {
            $usage = self::guestUsage($decision->guestId);
            $seen = self::seenQuestionIds($usage);
            $remaining = max(0, $limit - count($seen));
        } catch (Throwable) {
            // No tracking → plain per-request cap (same as the decision).
            return array_slice($orderedQuestionIds, 0, max(0, $decision->questionLimit), true);
        }

        $allowed = [];
        foreach ($orderedQuestionIds as $questionId) {
            if (in_array($questionId, $seen, true)) {
                $allowed[$questionId] = true;
            }
        }

        $fresh = [];
        foreach ($orderedQuestionIds as $questionId) {
            if (isset($allowed[$questionId])) {
                continue;
            }
            if (count($allowed) >= $limit || count($fresh) >= $remaining) {
                break;
            }
            $allowed[$questionId] = true;
            $fresh[] = $questionId;
        }

        $served = array_values(array_filter(
            $orderedQuestionIds,
            fn ($questionId) => isset($allowed[$questionId])
        ));

        if ($fresh !== []) {
            $seen = array_values(array_unique(array_merge($seen, $fresh)));
            $seen = array_slice($seen, 0, $limit);

            $usage->questions_used = count($seen);
            $usage->seen_question_ids = json_encode($seen);
            $usage->save();
        }

        return $served;
    }

    /**
     * `limit_info` for a questions payload (the contract the frontend already
     * renders: has_limit / question_limit / total_questions / …).
     *
     * @param  array<int, int>  $servedIds
     */
    public static function limitInfo(?ExamAccessDecision $decision, array $servedIds, int $totalQuestions): array
    {
        if ($decision === null) {
            return [
                'question_limit' => $totalQuestions,
                'total_questions' => $totalQuestions,
                'showing_questions' => count($servedIds),
                'has_limit' => false,
                'lock' => null,
                'requires_auth' => false,
                'requires_upgrade' => false,
                'guest_remaining' => null,
                'message' => 'You have full access to all questions.',
            ];
        }

        return $decision->limitInfo(count($servedIds), $totalQuestions);
    }

    /**
     * Question ids this user may answer inside this attempt (stored on the
     * attempt when the exam is capped, so submission/grading only ever counts
     * questions the student could actually see).
     *
     * @return array<int, int>|null  null = every question (uncapped)
     */
    public static function attemptQuestionIds(?User $user, Exam $exam): ?array
    {
        $decision = $user
            ? self::decideFor($user, $exam)
            : ExamAccessDecision::deny('AUTH_REQUIRED', 'Authentication required');

        if (! $decision->allowed) {
            return null; // caller denies first; null keeps legacy behaviour
        }

        $ordered = self::orderedQuestionIds($exam);

        if (! $decision->limited()) {
            return null;
        }

        $allowed = self::restrict($decision, $ordered);

        return count($allowed) >= count($ordered) ? null : $allowed;
    }

    /* ── guest storage ─────────────────────────────────────────────────── */

    protected static function guestUsage(string $guestId, ?string $fingerprint = null, ?string $ipAddress = null): GuestUsage
    {
        return GuestUsage::firstOrCreate(
            ['guest_id' => $guestId],
            [
                'questions_used' => 0,
                'seen_question_ids' => '[]',
                'fingerprint' => $fingerprint,
                'ip_address' => $ipAddress,
            ]
        );
    }

    /**
     * @return array<int, int>
     */
    protected static function seenQuestionIds(GuestUsage $usage): array
    {
        $raw = $usage->seen_question_ids ?? '[]';
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($decoded)) {
            // Legacy rows only carry the counter — honour it as a floor so
            // pre-existing usage cannot grant a fresh budget.
            $floor = (int) $usage->questions_used;

            return $floor > 0 ? array_map('intval', range(1, $floor)) : [];
        }

        return array_values(array_map('intval', $decoded));
    }
}
