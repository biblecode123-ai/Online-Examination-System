<?php

namespace App\Http\Middleware;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\StudyMaterial;
use App\Services\EntitlementService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Department ownership gate for student-facing content.
 *
 * Access priority (Ofijan access rules):
 *   1. profile completion / department selected  → DEPARTMENT_REQUIRED
 *   2. department ownership                      → DEPARTMENT_MISMATCH
 *   3. premium/audience                          → handled by the existing
 *                                                  `audience` middleware
 *
 * Applied next to `audience` on: exam show/questions/start routes and the
 * short-note show/stream/related-questions routes. List endpoints stay
 * ungated on purpose — students must still SEE every exam/note in the
 * catalogue; only opening the content is restricted.
 *
 * Content with no department link (national exams such as GAT/Grade 12,
 * general notes) stays open to every student once they have selected a
 * department. Staff bypass the gate entirely.
 */
class CheckDepartmentAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('sanctum') ?? $request->user();

        $model = $this->resolveModel($request);

        // No content model in the route (lists, attempt submit, …) — nothing to gate.
        if ($model === null) {
            return $next($request);
        }

        // Staff manage content for every department.
        if ($user && EntitlementService::isStaff($user)) {
            return $next($request);
        }

        // Guests: metadata routes stay visible; content routes that require
        // authentication are stopped by auth:sanctum before this middleware.
        if (! $user) {
            return $next($request);
        }

        // Priority 1+2: a student must have a department selected before
        // department-specific content can be opened — regardless of premium.
        if (! $user->department_id) {
            return $this->deny('DEPARTMENT_REQUIRED', 'Select your department before accessing department-specific content.');
        }

        $owned = $this->departmentIds($model);

        // Content not tied to any department (national/general) stays open.
        if ($owned->isEmpty()) {
            return $next($request);
        }

        if (! $owned->contains(fn ($id) => (int) $id === (int) $user->department_id)) {
            return $this->deny('DEPARTMENT_MISMATCH', 'This content is for another department.');
        }

        return $next($request);
    }

    private function deny(string $code, string $message)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'error_code' => $code,
        ], 403);
    }

    /**
     * Department ids the content belongs to. Empty collection = general
     * content that every department may open.
     */
    private function departmentIds($model): Collection
    {
        if ($model instanceof StudyMaterial) {
            $ids = collect([]);

            if ($model->department_id) {
                $ids->push($model->department_id);
            }

            $course = $model->relationLoaded('course') ? $model->course : $model->course()->with('departments')->first();
            if ($course) {
                $ids = $ids->merge($course->departments->pluck('departments.id'));
            }

            return $ids->filter()->unique()->values();
        }

        return collect([$model->department_id ?? null])->filter()->values();
    }

    /**
     * Resolve the gated content model from the route, mirroring
     * CheckAudienceEntitlement but covering the param names used by the
     * department-gated routes ({exam}, {examId}, {attempt}, {id}).
     */
    private function resolveModel(Request $request)
    {
        $exam = $request->route('exam');
        if ($exam) {
            return is_numeric($exam) ? Exam::find($exam) : $exam;
        }

        $examId = $request->route('examId');
        if ($examId) {
            return is_numeric($examId) ? Exam::find($examId) : $examId;
        }

        // real-exam-attempts/{attempt}/… → attempt id, resolve its exam.
        $attempt = $request->route('attempt');
        if ($attempt) {
            $model = is_numeric($attempt) ? ExamAttempt::find($attempt) : $attempt;

            return $model ? Exam::find($model->exam_id) : null;
        }

        $id = $request->route('id');
        if ($id && is_numeric($id)) {
            $path = $request->path();

            if (str_contains($path, 'short-notes') || str_contains($path, 'study-material')) {
                return StudyMaterial::find($id);
            }

            // Submit/result routes carry an ATTEMPT id, not an exam id.
            if (str_contains($path, 'attempt')) {
                $model = ExamAttempt::find($id);

                return $model ? Exam::find($model->exam_id) : null;
            }

            if (str_contains($path, 'exam') || str_contains($path, 'quiz')) {
                return Exam::find($id);
            }
        }

        return null;
    }
}
