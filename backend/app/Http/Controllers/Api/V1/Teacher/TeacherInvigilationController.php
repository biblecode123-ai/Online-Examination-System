<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamIncident;
use App\Models\ExamIncidentReview;
use App\Models\ExamInvigilator;
use App\Models\ExamInvigilatorReport;
use App\Models\User;
use App\Services\Invigilation\InvigilationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The examination creator's side of the module: assigning invigilators,
 * reviewing incidents and reviewing/acknowledging supervision reports.
 *
 * The creator stays responsible for questions, marking, grading and results.
 * Nothing here writes to attempts, answers, scores or results.
 */
class TeacherInvigilationController extends BaseController
{
    public function __construct(private InvigilationService $invigilation)
    {
    }

    /** An exam the acting user may manage: own exam, or any exam for an admin. */
    private function governedExam(Request $request, int $examId): ?Exam
    {
        $query = Exam::query()->with(['department:id,name', 'course:id,name,code', 'category:id,name,slug'])->whereKey($examId);

        if (! $this->invigilation->isAdmin($request->user())) {
            $query->where('created_by', $request->user()->id);
        }

        return $query->first();
    }

    /** An incident the acting user may review: own exam, or any for an admin. */
    private function reviewableIncident(Request $request, int $incidentId): ?ExamIncident
    {
        $incident = ExamIncident::query()->with('exam')->find($incidentId);

        if (! $incident || ! $incident->exam) {
            return null;
        }

        if ($this->invigilation->isAdmin($request->user())
            || $this->invigilation->isExamOwner($request->user(), $incident->exam)) {
            return $incident;
        }

        return null;
    }

    private function reviewableReport(Request $request, int $reportId): ?ExamInvigilatorReport
    {
        $report = ExamInvigilatorReport::query()->with('exam')->find($reportId);

        if (! $report || ! $report->exam) {
            return null;
        }

        if ($this->invigilation->isAdmin($request->user())
            || $this->invigilation->isExamOwner($request->user(), $report->exam)) {
            return $report;
        }

        return null;
    }

    private function examIsLocked(Exam $exam): bool
    {
        return in_array($exam->lifecycle_status, ['started', 'completed'], true);
    }

    /* ── exam list for the assignment screen ─────────────────── */

    public function exams(Request $request): JsonResponse
    {
        $query = Exam::query()->with(['department:id,name'])->orderByDesc('id');

        if (! $this->invigilation->isAdmin($request->user())) {
            $query->where('created_by', $request->user()->id);
        }

        if ($request->filled('search')) {
            $term = '%'.$request->query('search').'%';
            $query->where('exam_title', 'like', $term);
        }

        $exams = $query->limit(200)->get()->map(function (Exam $exam) {
            $payload = $this->invigilation->examPayload($exam);
            $payload['invigilators_count'] = ExamInvigilator::query()
                ->where('exam_id', $exam->id)
                ->whereIn('status', ExamInvigilator::ACTIVE_STATUSES)
                ->count();
            $payload['reports_submitted'] = ExamInvigilatorReport::query()->where('exam_id', $exam->id)->count();
            $payload['incidents_count'] = ExamIncident::query()->where('exam_id', $exam->id)->count();

            return $payload;
        });

        return $this->successResponse(['items' => $exams]);
    }

    /* ── assignments ─────────────────────────────────────────── */

    public function assignments(Request $request, int $examId): JsonResponse
    {
        $exam = $this->governedExam($request, $examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        return $this->successResponse($this->assignmentList($examId));
    }

    private function assignmentList(int $examId): array
    {
        $rows = ExamInvigilator::query()
            ->where('exam_id', $examId)
            ->whereNotIn('status', [ExamInvigilator::STATUS_CANCELLED])
            ->with(['teacher:id,name,email,department_id', 'report'])
            ->orderByRaw("CASE WHEN role = 'lead' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();

        return [
            'items' => $rows->map(function (ExamInvigilator $row) {
                $payload = $this->invigilation->assignmentPayload($row);
                $payload['report'] = $row->report ? $this->invigilation->reportPayload($row->report) : null;

                return $payload;
            })->values()->all(),
        ];
    }

    /**
     * Search teachers for the picker. Returns each teacher's current status on
     * this exam and any schedule conflict.
     */
    public function teachers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:120',
            'department_id' => 'nullable|integer|exists:departments,id',
            'exam_id' => 'nullable|integer|exists:exams,id',
        ]);

        $exam = isset($validated['exam_id']) ? $this->governedExam($request, (int) $validated['exam_id']) : null;
        if (isset($validated['exam_id']) && ! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $query = User::query()
            ->whereHas('role', fn ($role) => $role->where('slug', 'teacher'))
            ->where('is_active', true)
            ->orderBy('name');

        if (! empty($validated['q'])) {
            $term = '%'.$validated['q'].'%';
            $query->where(function ($inner) use ($term) {
                $inner->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('id', (int) $validated['q']);
            });
        }

        if (! empty($validated['department_id'])) {
            $query->where('department_id', (int) $validated['department_id']);
        }

        $teachers = $query->limit(50)->get()->map(function (User $teacher) use ($exam) {
            $assignment = $exam
                ? ExamInvigilator::query()->where('exam_id', $exam->id)->where('teacher_id', $teacher->id)->first()
                : null;

            return [
                'id' => $teacher->id,
                'name' => $teacher->name,
                'email' => $teacher->email,
                'staff_id' => (string) $teacher->id,
                'department_id' => $teacher->department_id,
                'is_creator' => $exam ? (int) $exam->created_by === (int) $teacher->id : false,
                'assignment_status' => $assignment?->status,
                'assignment_role' => $assignment?->role,
                'conflicts' => $exam ? $this->invigilation->conflictsFor($teacher, $exam) : [],
            ];
        });

        return $this->successResponse(['items' => $teachers]);
    }

    public function assign(Request $request, int $examId): JsonResponse
    {
        $exam = $this->governedExam($request, $examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $user = $request->user();
        $isAdmin = $this->invigilation->isAdmin($user);

        if ($this->examIsLocked($exam) && ! $isAdmin) {
            return $this->errorResponse('This examination has already started. Invigilator assignments are locked.', 409);
        }

        $validated = $request->validate([
            'invigilator_ids' => 'required|array|min:1|max:20',
            'invigilator_ids.*' => 'integer|exists:users,id',
            'lead_id' => 'nullable|integer|exists:users,id',
            'notes' => 'nullable|string|max:2000',
            'override_conflicts' => 'nullable|boolean',
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['invigilator_ids'])));

        // The creator cannot invigilate their own examination: they already
        // control questions, marking and results.
        if (in_array((int) $exam->created_by, $ids, true)) {
            return $this->validationErrorResponse([
                'invigilator_ids' => ['The examination creator cannot be assigned as an invigilator for this examination.'],
            ]);
        }

        if (! empty($validated['lead_id']) && ! in_array((int) $validated['lead_id'], $ids, true)) {
            return $this->validationErrorResponse([
                'lead_id' => ['The lead invigilator must be one of the selected invigilators.'],
            ]);
        }

        $teachers = User::query()
            ->whereIn('id', $ids)
            ->whereHas('role', fn ($role) => $role->where('slug', 'teacher'))
            ->get();

        if ($teachers->count() !== count($ids)) {
            return $this->validationErrorResponse([
                'invigilator_ids' => ['Every selected user must be an active teacher account.'],
            ]);
        }

        // Schedule conflicts block the assignment unless an administrator
        // explicitly overrides them.
        $conflicts = [];
        foreach ($teachers as $teacher) {
            foreach ($this->invigilation->conflictsFor($teacher, $exam) as $conflict) {
                $conflicts[] = $conflict + ['teacher_id' => $teacher->id, 'teacher_name' => $teacher->name];
            }
        }

        $override = (bool) ($validated['override_conflicts'] ?? false);
        if ($conflicts !== [] && ! $override) {
            return $this->errorResponse(
                'Some selected teachers already supervise another examination at an overlapping time.',
                422,
                ['conflicts' => $conflicts],
            );
        }
        if ($conflicts !== [] && $override && ! $isAdmin) {
            return $this->forbiddenResponse('Only an examination administrator can override a schedule conflict.');
        }

        $created = [];

        DB::transaction(function () use ($exam, $ids, $validated, $user, $conflicts, $override, &$created) {
            $leadId = isset($validated['lead_id']) ? (int) $validated['lead_id'] : null;

            foreach ($ids as $teacherId) {
                $assignment = ExamInvigilator::query()
                    ->where('exam_id', $exam->id)
                    ->where('teacher_id', $teacherId)
                    ->first();

                $role = $leadId === $teacherId ? ExamInvigilator::ROLE_LEAD : ExamInvigilator::ROLE_INVIGILATOR;
                $hadConflict = collect($conflicts)->where('teacher_id', $teacherId)->isNotEmpty();

                if ($assignment) {
                    $assignment->update([
                        'role' => $role,
                        'status' => in_array($assignment->status, [ExamInvigilator::STATUS_CANCELLED, ExamInvigilator::STATUS_DECLINED], true)
                            ? ExamInvigilator::STATUS_PENDING
                            : $assignment->status,
                        'assigned_by' => $user->id,
                        'assigned_at' => $assignment->assigned_at ?? now(),
                        'conflict_override' => $hadConflict ? $override : $assignment->conflict_override,
                        'conflict_override_by' => $hadConflict && $override ? $user->id : $assignment->conflict_override_by,
                        'notes' => $validated['notes'] ?? $assignment->notes,
                    ]);
                } else {
                    $assignment = ExamInvigilator::create([
                        'exam_id' => $exam->id,
                        'teacher_id' => $teacherId,
                        'assigned_by' => $user->id,
                        'role' => $role,
                        'status' => ExamInvigilator::STATUS_PENDING,
                        'conflict_override' => $override && $hadConflict,
                        'conflict_override_by' => $override && $hadConflict ? $user->id : null,
                        'notes' => $validated['notes'] ?? null,
                        'assigned_at' => now(),
                    ]);
                }

                if ($leadId !== null && $teacherId !== $leadId) {
                    ExamInvigilator::query()
                        ->where('exam_id', $exam->id)
                        ->where('teacher_id', '!=', $leadId)
                        ->update(['role' => ExamInvigilator::ROLE_INVIGILATOR]);
                }

                $created[] = $assignment;
            }
        });

        foreach ($created as $assignment) {
            $this->invigilation->log($user, 'assignment_created', $assignment->id, 'Invigilator assigned.', [
                'exam_id' => $exam->id,
                'teacher_id' => $assignment->teacher_id,
                'role' => $assignment->role,
            ]);

            $this->invigilation->notify(
                $assignment->teacher_id,
                'New invigilation assignment',
                'You were assigned to invigilate "'.$exam->exam_title.'". Please accept or decline it.',
                'info',
                ['exam_id' => $exam->id, 'assignment_id' => $assignment->id],
            );
        }

        return $this->successResponse(
            $this->assignmentList($exam->id),
            'Invigilator assignments saved.',
        );
    }

    public function updateAssignment(Request $request, int $examId, int $teacherId): JsonResponse
    {
        $exam = $this->governedExam($request, $examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        if ($this->examIsLocked($exam) && ! $this->invigilation->isAdmin($request->user())) {
            return $this->errorResponse('This examination has already started. Invigilator assignments are locked.', 409);
        }

        $assignment = ExamInvigilator::query()
            ->where('exam_id', $examId)
            ->where('teacher_id', $teacherId)
            ->first();

        if (! $assignment) {
            return $this->notFoundResponse('Assignment not found.');
        }

        $validated = $request->validate([
            'role' => 'sometimes|in:lead,invigilator',
            'notes' => 'nullable|string|max:2000',
        ]);

        DB::transaction(function () use ($assignment, $validated) {
            if (($validated['role'] ?? null) === ExamInvigilator::ROLE_LEAD) {
                ExamInvigilator::query()
                    ->where('exam_id', $assignment->exam_id)
                    ->where('id', '!=', $assignment->id)
                    ->update(['role' => ExamInvigilator::ROLE_INVIGILATOR]);
            }

            $assignment->update($validated + ['assigned_by' => $assignment->assigned_by]);
        });

        $this->invigilation->log($request->user(), 'assignment_updated', $assignment->id, 'Invigilation assignment updated.', [
            'exam_id' => $examId,
            'teacher_id' => $teacherId,
        ]);

        return $this->successResponse($this->assignmentList($examId), 'Assignment updated.');
    }

    public function removeAssignment(Request $request, int $examId, int $teacherId): JsonResponse
    {
        $exam = $this->governedExam($request, $examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        if ($this->examIsLocked($exam) && ! $this->invigilation->isAdmin($request->user())) {
            return $this->errorResponse('This examination has already started. Invigilator assignments are locked.', 409);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
            'replace' => 'nullable|boolean',
        ]);

        $assignment = ExamInvigilator::query()
            ->where('exam_id', $examId)
            ->where('teacher_id', $teacherId)
            ->first();

        if (! $assignment) {
            return $this->notFoundResponse('Assignment not found.');
        }

        // Cancelled/reassigned rows are kept so the supervision history stays
        // complete; nothing is hard-deleted.
        $assignment->update([
            'status' => ! empty($validated['replace'])
                ? ExamInvigilator::STATUS_REASSIGNED
                : ExamInvigilator::STATUS_CANCELLED,
            'notes' => $validated['reason'] ?? $assignment->notes,
        ]);

        $this->invigilation->log($request->user(), 'assignment_removed', $assignment->id, 'Invigilator removed from the examination.', [
            'exam_id' => $examId,
            'teacher_id' => $teacherId,
            'reason' => $validated['reason'] ?? null,
        ]);

        $this->invigilation->notify(
            $teacherId,
            'Invigilation assignment removed',
            'Your assignment for "'.$exam->exam_title.'" was removed by the examination creator.',
            'warning',
            ['exam_id' => $examId, 'assignment_id' => $assignment->id],
        );

        return $this->successResponse($this->assignmentList($examId), 'Assignment removed.');
    }

    /* ── incidents ───────────────────────────────────────────── */

    public function incidents(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = ExamIncident::query()->with(['student:id,name,email', 'invigilator:id,name,email', 'exam:id,exam_title']);

        if (! $this->invigilation->isAdmin($user)) {
            $query->whereHas('exam', fn ($exam) => $exam->where('created_by', $user->id));
        }

        if ($request->filled('exam_id')) {
            $query->where('exam_id', (int) $request->query('exam_id'));
        }
        if ($request->filled('student_id')) {
            $query->where('student_id', (int) $request->query('student_id'));
        }
        if ($request->filled('category')) {
            $query->where('incident_type', $request->query('category'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('severity')) {
            $query->where('severity', $request->query('severity'));
        }

        $incidents = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $incidents->getCollection()->transform(fn (ExamIncident $incident) => $this->invigilation->incidentPayload($incident));

        return $this->successResponse($incidents);
    }

    public function incident(Request $request, int $incidentId): JsonResponse
    {
        $incident = $this->reviewableIncident($request, $incidentId);
        if (! $incident) {
            return $this->notFoundResponse('Incident not found.');
        }

        return $this->successResponse($this->invigilation->incidentPayload($incident));
    }

    /**
     * Review an incident. Actions append to the review trail; the original
     * report is never rewritten.
     */
    public function reviewIncident(Request $request, int $incidentId): JsonResponse
    {
        $incident = $this->reviewableIncident($request, $incidentId);
        if (! $incident) {
            return $this->notFoundResponse('Incident not found.');
        }

        $validated = $request->validate([
            'action' => 'required|in:note,under_review,request_clarification,student_response,forward,resolve,dismiss',
            'comments' => 'nullable|string|max:5000',
            'student_response' => 'nullable|string|max:5000',
        ]);

        $user = $request->user();
        $comments = $validated['comments'] ?? null;
        $status = $incident->status;
        $reviewType = ExamIncidentReview::TYPE_NOTE;

        switch ($validated['action']) {
            case 'under_review':
                $status = ExamIncident::STATUS_UNDER_REVIEW;
                $reviewType = ExamIncidentReview::TYPE_STATUS_CHANGE;
                break;
            case 'request_clarification':
                if (! $comments) {
                    return $this->validationErrorResponse(['comments' => ['Write what you need clarified.']]);
                }
                $status = ExamIncident::STATUS_AWAITING_INVIGILATOR;
                $reviewType = ExamIncidentReview::TYPE_CLARIFICATION_REQUEST;
                break;
            case 'student_response':
                if (empty($validated['student_response'])) {
                    return $this->validationErrorResponse(['student_response' => ['Write the student response.']]);
                }
                $status = ExamIncident::STATUS_UNDER_REVIEW;
                $reviewType = ExamIncidentReview::TYPE_STUDENT_RESPONSE;
                break;
            case 'forward':
                if (! $this->invigilation->isAdmin($user) && $incident->severity !== ExamIncident::SEVERITY_HIGH) {
                    return $this->validationErrorResponse([
                        'action' => ['Only high-severity incidents are forwarded to an administrator. Raise the severity or contact an administrator.'],
                    ]);
                }
                $status = ExamIncident::STATUS_FORWARDED;
                $reviewType = ExamIncidentReview::TYPE_FORWARD;
                break;
            case 'resolve':
                $status = ExamIncident::STATUS_RESOLVED;
                $reviewType = ExamIncidentReview::TYPE_STATUS_CHANGE;
                break;
            case 'dismiss':
                $status = ExamIncident::STATUS_DISMISSED;
                $reviewType = ExamIncidentReview::TYPE_STATUS_CHANGE;
                break;
        }

        DB::transaction(function () use ($incident, $user, $validated, $comments, $status, $reviewType) {
            $updates = [
                'status' => $status,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ];

            if ($comments !== null) {
                $updates['review_notes'] = $comments;
            }

            if (! empty($validated['student_response'])) {
                $updates['student_response'] = $validated['student_response'];
            }

            if ($status === ExamIncident::STATUS_FORWARDED) {
                $updates['forwarded_by'] = $user->id;
                $updates['forwarded_at'] = now();
            }

            $incident->update($updates);

            ExamIncidentReview::create([
                'incident_id' => $incident->id,
                'reviewer_id' => $user->id,
                'review_type' => $reviewType,
                'comments' => $comments ?? ($validated['student_response'] ?? null),
                'decision' => null,
            ]);
        });

        $this->invigilation->log($user, 'incident_reviewed', $incident->id, 'Incident reviewed: '.$validated['action'].'.', [
            'exam_id' => $incident->exam_id,
            'status' => $status,
        ]);

        $this->invigilation->notify(
            $incident->invigilator_id,
            'Incident review updated',
            'Your incident '.$incident->reference.' is now "'.str_replace('_', ' ', $status).'".',
            'info',
            ['incident_id' => $incident->id, 'exam_id' => $incident->exam_id],
        );

        if ($status === ExamIncident::STATUS_FORWARDED) {
            $this->invigilation->notifyAdmins(
                'Serious incident forwarded',
                'Incident '.$incident->reference.' was forwarded to the examination administrator.',
                'danger',
                ['incident_id' => $incident->id, 'exam_id' => $incident->exam_id],
            );
        }

        return $this->successResponse($this->invigilation->incidentPayload($incident->fresh()), 'Incident updated.');
    }

    /* ── supervision reports ─────────────────────────────────── */

    public function reports(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = ExamInvigilator::query()
            ->with(['teacher:id,name,email', 'exam:id,exam_title,created_by,active_from,total_time'])
            ->whereIn('status', [ExamInvigilator::STATUS_PENDING, ExamInvigilator::STATUS_ACCEPTED, ExamInvigilator::STATUS_COMPLETED]);

        if (! $this->invigilation->isAdmin($user)) {
            $query->whereHas('exam', fn ($exam) => $exam->where('created_by', $user->id));
        }

        if ($request->filled('exam_id')) {
            $query->where('exam_id', (int) $request->query('exam_id'));
        }

        $assignments = $query->orderByDesc('id')->get();

        $reports = ExamInvigilatorReport::query()
            ->whereIn('exam_id', $assignments->pluck('exam_id')->unique()->all())
            ->whereIn('invigilator_id', $assignments->pluck('teacher_id')->unique()->all())
            ->get()
            ->keyBy(fn (ExamInvigilatorReport $report) => $report->exam_id.'-'.$report->invigilator_id);

        $items = $assignments->map(function (ExamInvigilator $assignment) use ($reports) {
            $report = $reports->get($assignment->exam_id.'-'.$assignment->teacher_id);

            return [
                'assignment_id' => $assignment->id,
                'exam_id' => $assignment->exam_id,
                'exam_title' => $assignment->exam?->exam_title,
                'invigilator' => $assignment->teacher
                    ? ['id' => $assignment->teacher->id, 'name' => $assignment->teacher->name]
                    : null,
                'assignment_status' => $assignment->status,
                'report_status' => $report?->status ?? 'pending_submission',
                'report_id' => $report?->id,
                'attendance' => $report ? [
                    'total_registered' => $report->total_registered,
                    'present' => $report->present_students,
                    'absent' => $report->absent_students,
                    'late' => $report->late_students,
                ] : null,
                'incidents_count' => ExamIncident::query()->where('exam_id', $assignment->exam_id)->count(),
                'submitted_at' => $report?->submitted_at?->toIso8601String(),
                'acknowledged_at' => $report?->acknowledged_at?->toIso8601String(),
            ];
        })->values();

        if ($request->filled('status')) {
            $items = $items->where('report_status', $request->query('status'))->values();
        }

        return $this->successResponse(['items' => $items, 'count' => $items->count()]);
    }

    public function report(Request $request, int $reportId): JsonResponse
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        $incidents = ExamIncident::query()
            ->where('exam_id', $report->exam_id)
            ->get()
            ->map(fn (ExamIncident $incident) => [
                'id' => $incident->id,
                'reference' => $incident->reference,
                'incident_type_label' => $incident->typeLabel(),
                'severity' => $incident->severity,
                'status' => $incident->status,
            ])
            ->values();

        return $this->successResponse(
            $this->invigilation->reportPayload($report) + ['incidents' => $incidents],
        );
    }

    public function reviewReport(Request $request, int $reportId): JsonResponse
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        $validated = $request->validate([
            'comments' => 'required|string|max:5000',
        ]);

        $report->update([
            'status' => ExamInvigilatorReport::STATUS_UNDER_REVIEW,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_comments' => $validated['comments'],
        ]);

        $this->invigilation->log($request->user(), 'report_reviewed', $report->id, 'Supervision report review comment added.', [
            'exam_id' => $report->exam_id,
        ]);

        return $this->successResponse($this->invigilation->reportPayload($report->fresh()), 'Review comment saved.');
    }

    public function requestClarification(Request $request, int $reportId): JsonResponse
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        if ($report->status === ExamInvigilatorReport::STATUS_ACKNOWLEDGED) {
            return $this->errorResponse('An acknowledged report can no longer be sent for clarification.', 409);
        }

        $validated = $request->validate([
            'message' => 'required|string|max:5000',
        ]);

        $report->update([
            'status' => ExamInvigilatorReport::STATUS_CLARIFICATION,
            'clarification_request' => $validated['message'],
            'clarification_requested_at' => now(),
            'clarification_requested_by' => $request->user()->id,
        ]);

        $this->invigilation->log($request->user(), 'report_clarification_requested', $report->id, 'Clarification requested on a supervision report.', [
            'exam_id' => $report->exam_id,
        ]);

        $this->invigilation->notify(
            $report->invigilator_id,
            'Clarification requested',
            'The examination creator asked for clarification on your supervision report.',
            'warning',
            ['report_id' => $report->id, 'exam_id' => $report->exam_id],
        );

        return $this->successResponse($this->invigilation->reportPayload($report->fresh()), 'Clarification requested.');
    }

    public function acknowledge(Request $request, int $reportId): JsonResponse
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        if ($report->status === ExamInvigilatorReport::STATUS_ACKNOWLEDGED) {
            return $this->errorResponse('This report is already acknowledged.', 409);
        }

        $validated = $request->validate([
            'comments' => 'nullable|string|max:5000',
        ]);

        $report->update([
            'status' => ExamInvigilatorReport::STATUS_ACKNOWLEDGED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => $report->reviewed_at ?? now(),
            'review_comments' => $validated['comments'] ?? $report->review_comments,
            'acknowledged_at' => now(),
            'acknowledged_by' => $request->user()->id,
        ]);

        $this->invigilation->log($request->user(), 'report_acknowledged', $report->id, 'Supervision report acknowledged.', [
            'exam_id' => $report->exam_id,
        ]);

        $this->invigilation->notify(
            $report->invigilator_id,
            'Supervision report acknowledged',
            'Your supervision report was reviewed and acknowledged.',
            'success',
            ['report_id' => $report->id, 'exam_id' => $report->exam_id],
        );

        return $this->successResponse($this->invigilation->reportPayload($report->fresh()), 'Report acknowledged.');
    }

    /** Download the official supervision report as a PDF. */
    public function exportReportPdf(Request $request, int $reportId)
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        $payload = $this->invigilation->reportPayload($report);
        $rows = [
            'Examination' => $payload['exam_title'],
            'Invigilator' => $payload['invigilator']['name'] ?? '',
            'Report status' => $payload['status'],
            'Submitted at' => $payload['submitted_at'],
            'Total registered' => $payload['attendance']['total_registered'],
            'Present' => $payload['attendance']['present'],
            'Absent' => $payload['attendance']['absent'],
            'Late' => $payload['attendance']['late'],
            'Excused' => $payload['attendance']['excused'],
            'Left early' => $payload['attendance']['left_early'],
            'Examination conducted successfully' => $payload['supervision']['conducted_successfully'] ? 'Yes' : 'No',
            'Interruptions' => $payload['supervision']['interruptions_note'],
            'Technical problems' => $payload['supervision']['technical_issues'],
            'General observations' => $payload['general_observations'],
            'Declaration confirmed' => $payload['declaration_confirmed'] ? 'Yes' : 'No',
        ];

        $html = '<h2 style="font-family:DejaVu Sans, sans-serif;">Invigilation Supervision Report</h2>'
            .'<table width="100%" cellpadding="6" style="border-collapse:collapse;font-family:DejaVu Sans, sans-serif;font-size:12px;">';
        foreach ($rows as $label => $value) {
            $html .= '<tr><td style="border:1px solid #ccc;width:40%;background:#f5f5f5;">'.e($label).'</td>'
                .'<td style="border:1px solid #ccc;">'.e((string) ($value ?? '')).'</td></tr>';
        }
        $html .= '</table>';

        $this->invigilation->log($request->user(), 'report_exported_pdf', $report->id, 'Supervision report PDF downloaded.', [
            'exam_id' => $report->exam_id,
        ]);

        return Pdf::loadHTML($html)->download('supervision-report-'.$report->id.'.pdf');
    }

    /** Download a supervision report as CSV (printable, no extra dependency). */
    public function exportReport(Request $request, int $reportId): StreamedResponse|JsonResponse
    {
        $report = $this->reviewableReport($request, $reportId);
        if (! $report) {
            return $this->notFoundResponse('Supervision report not found.');
        }

        $payload = $this->invigilation->reportPayload($report);
        $filename = 'supervision-report-'.$report->id.'.csv';

        $this->invigilation->log($request->user(), 'report_exported', $report->id, 'Supervision report exported.', [
            'exam_id' => $report->exam_id,
        ]);

        return response()->streamDownload(function () use ($payload) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Field', 'Value']);
            fputcsv($out, ['Exam', $payload['exam_title']]);
            fputcsv($out, ['Invigilator', $payload['invigilator']['name'] ?? '']);
            fputcsv($out, ['Status', $payload['status']]);
            fputcsv($out, ['Total registered', $payload['attendance']['total_registered']]);
            fputcsv($out, ['Present', $payload['attendance']['present']]);
            fputcsv($out, ['Absent', $payload['attendance']['absent']]);
            fputcsv($out, ['Late', $payload['attendance']['late']]);
            fputcsv($out, ['Excused', $payload['attendance']['excused']]);
            fputcsv($out, ['Left early', $payload['attendance']['left_early']]);
            fputcsv($out, ['Conducted successfully', $payload['supervision']['conducted_successfully'] ? 'yes' : 'no']);
            fputcsv($out, ['Interruptions', $payload['supervision']['interruptions_note']]);
            fputcsv($out, ['Technical issues', $payload['supervision']['technical_issues']]);
            fputcsv($out, ['General observations', $payload['general_observations']]);
            fputcsv($out, ['Submitted at', $payload['submitted_at']]);
            fputcsv($out, ['Declaration confirmed', $payload['declaration_confirmed'] ? 'yes' : 'no']);
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
