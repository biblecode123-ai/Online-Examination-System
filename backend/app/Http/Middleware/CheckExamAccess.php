<?php

namespace App\Http\Middleware;

use App\Models\Exam;
use App\Services\Exam\ExamAccessService;
use Closure;
use Illuminate\Http\Request;

/**
 * Route-level exam access gate (`exam.access`).
 *
 * Answers — server-side, BEFORE any question row is read:
 *   1. authentication status (guest vs signed-in student),
 *   2. the student's department vs the exam's department,
 *   3. whether the exam is Free or Premium,
 *   4. the department's available-question count (Premium eligibility),
 *   5. whether the student holds Premium,
 *   6. how many questions this requester may still open.
 *
 * A denial is a 403 carrying the exact `code` the frontend maps to its lock
 * dialog (DEPARTMENT_REQUIRED / DEPARTMENT_MISMATCH / GUEST_LIMIT_REACHED /
 * INSUFFICIENT_ENTITLEMENT). The decision is cached on the request so the
 * controller can cap the payload with the very same numbers — direct API
 * calls, refreshes, URL changes and other exams all go through this gate.
 */
class CheckExamAccess
{
    public function handle(Request $request, Closure $next)
    {
        $exam = $this->resolveExam($request);

        // Not an exam-content route (lists, unrelated params) — nothing to gate.
        if ($exam === null) {
            return $next($request);
        }

        $decision = ExamAccessService::decide($request, $exam);

        if (! $decision->allowed) {
            return response()->json($decision->denialPayload(), 403);
        }

        $response = $next($request);

        // Persist the guest identity so its 10-question budget survives
        // refreshes, exam switches and new sessions. The value is HMAC-signed
        // (uuid.sig, see ExamAccessService::signGuestId) so a fabricated
        // cookie is never accepted as a trusted budget identity.
        if ($decision->guest && $decision->guestId) {
            $response->cookie(
                ExamAccessService::GUEST_COOKIE,
                ExamAccessService::signGuestId($decision->guestId),
                60 * 24 * 30
            );
        }

        return $response;
    }

    /**
     * The exam behind this route ({exam}, {examId} or {id} on exam paths).
     */
    private function resolveExam(Request $request): ?Exam
    {
        $param = $request->route('exam') ?? $request->route('examId');

        if ($param !== null) {
            return is_numeric($param) ? Exam::find($param) : ($param instanceof Exam ? $param : null);
        }

        $id = $request->route('id');
        if ($id === null || ! is_numeric($id)) {
            return null;
        }

        $path = $request->path();
        if (! str_contains($path, 'exam') || str_contains($path, 'attempt')) {
            return null;
        }

        return Exam::find($id);
    }
}
