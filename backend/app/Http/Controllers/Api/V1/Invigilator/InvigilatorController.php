<?php

namespace App\Http\Controllers\Api\V1\Invigilator;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttendance;
use App\Models\ExamIncident;
use App\Models\ExamIncidentEvidence;
use App\Models\ExamIncidentReview;
use App\Models\ExamInvigilator;
use App\Models\ExamInvigilatorReport;
use App\Models\ExamStudent;
use App\Services\Invigilation\InvigilationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The invigilator's own workspace: assigned examinations, duty acceptance,
 * student attendance, incident reporting and supervision reports.
 *
 * Every action re-checks the assignment on the server; an exam id taken from
 * the URL is never trusted on its own.
 */
class InvigilatorController extends BaseController
{
    public function __construct(private InvigilationService $invigilation)
    {
    }

    private function assignment(Request $request, int $examId, bool $mustBeAccepted = false): ?ExamInvigilator
    {
        $assignment = $this->invigilation->assignmentFor($request->user(), $examId);

        if (! $assignment) {
            return null;
        }

        if ($mustBeAccepted && $assignment->status === ExamInvigilator::STATUS_PENDING) {
            return null;
        }

        return $assignment;
    }

    private function examOrNull(int $examId): ?Exam
    {
        return Exam::query()->with(['department:id,name', 'course:id,name,code', 'category:id,name,slug'])->find($examId);
    }

    /* ── dashboard ───────────────────────────────────────────── */

    public function summary(Request $request): JsonResponse
    {
        $teacherId = $request->user()->id;
        $rows = ExamInvigilator::query()
            ->where('teacher_id', $teacherId)
            ->whereIn('status', ExamInvigilator::ACTIVE_STATUSES)
            ->with('exam')
            ->get();

        $now = now();
        $stats = [
            'total_assigned' => $rows->count(),
            'pending' => $rows->where('status', ExamInvigilator::STATUS_PENDING)->count(),
            'upcoming' => 0,
            'ongoing' => 0,
            'completed' => 0,
            'reports_pending' => 0,
        ];

        foreach ($rows as $row) {
            $exam = $row->exam;
            if (! $exam) {
                continue;
            }

            [$start, $end] = $this->invigilation->examWindow($exam);

            if ($exam->lifecycle_status === 'completed' || ($end && $end->isPast())) {
                $stats['completed']++;
            } elseif ($start && $end && $start->lte($now) && $end->gte($now)) {
                $stats['ongoing']++;
            } elseif ($start && $start->isFuture()) {
                $stats['upcoming']++;
            }

            $hasReport = ExamInvigilatorReport::query()
                ->where('exam_id', $exam->id)
                ->where('invigilator_id', $teacherId)
                ->exists();

            if (! $hasReport && $row->status === ExamInvigilator::STATUS_ACCEPTED) {
                $stats['reports_pending']++;
            }
        }

        return $this->successResponse($stats);
    }

    public function examinations(Request $request): JsonResponse
    {
        $query = ExamInvigilator::query()
            ->where('teacher_id', $request->user()->id)
            ->with(['exam.department:id,name', 'exam.course:id,name,code', 'exam.category:id,name,slug']);

        if ($request->filled('status') && in_array($request->query('status'), ExamInvigilator::STATUSES, true)) {
            $query->where('status', $request->query('status'));
        } else {
            $query->whereIn('status', ExamInvigilator::ACTIVE_STATUSES);
        }

        $assignments = $query->orderByDesc('id')->get();

        $items = $assignments
            ->filter(fn (ExamInvigilator $row) => $row->exam !== null)
            ->map(function (ExamInvigilator $row) {
                $report = ExamInvigilatorReport::query()
                    ->where('exam_id', $row->exam_id)
                    ->where('invigilator_id', $row->teacher_id)
                    ->first();

                return [
                    'assignment_id' => $row->id,
                    'assignment_role' => $row->role,
                    'assignment_status' => $row->status,
                    'exam' => $this->invigilation->examPayload($row->exam),
                    'report_status' => $report?->status,
                    'report_id' => $report?->id,
                    'has_report' => (bool) $report,
                    'incidents_count' => ExamIncident::query()->where('exam_id', $row->exam_id)->count(),
                ];
            })
            ->values();

        return $this->successResponse([
            'items' => $items,
            'count' => $items->count(),
        ]);
    }

    public function show(Request $request, int $examId): JsonResponse
    {
        $assignment = $this->assignment($request, $examId);
        if (! $assignment) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $exam = $this->examOrNull($examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $invigilators = ExamInvigilator::query()
            ->where('exam_id', $examId)
            ->whereIn('status', ExamInvigilator::ACTIVE_STATUSES)
            ->with('teacher:id,name,email')
            ->get()
            ->map(fn (ExamInvigilator $row) => $this->invigilation->assignmentPayload($row));

        $report = ExamInvigilatorReport::query()
            ->where('exam_id', $examId)
            ->where('invigilator_id', $request->user()->id)
            ->first();

        return $this->successResponse([
            'exam' => $this->invigilation->examPayload($exam),
            'assignment' => $this->invigilation->assignmentPayload($assignment),
            'invigilators' => $invigilators,
            'students' => $this->students($examId),
            'attendance_summary' => $this->invigilation->attendanceSummary($examId),
            'report' => $report ? $this->invigilation->reportPayload($report) : null,
            'incidents_count' => ExamIncident::query()->where('exam_id', $examId)->count(),
        ]);
    }

    private function students(int $examId): array
    {
        return ExamStudent::query()
            ->where('exam_id', $examId)
            ->where('is_active', true)
            ->with('student:id,name,email,department_id')
            ->get()
            ->pluck('student')
            ->filter()
            ->map(fn ($student) => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'department_id' => $student->department_id,
            ])
            ->values()
            ->all();
    }

    /* ── assignment acceptance ───────────────────────────────── */

    public function accept(Request $request, int $assignmentId): JsonResponse
    {
        $assignment = ExamInvigilator::query()
            ->whereKey($assignmentId)
            ->where('teacher_id', $request->user()->id)
            ->first();

        if (! $assignment) {
            return $this->notFoundResponse('Assignment not found.');
        }

        if ($assignment->status !== ExamInvigilator::STATUS_PENDING) {
            return $this->errorResponse('Only a pending assignment can be accepted.', 409);
        }

        $assignment->update([
            'status' => ExamInvigilator::STATUS_ACCEPTED,
            'accepted_at' => now(),
        ]);

        $this->invigilation->log($request->user(), 'assignment_accepted', $assignment->id, 'Invigilator accepted the assignment.', [
            'exam_id' => $assignment->exam_id,
        ]);

        if ($assignment->exam) {
            $this->invigilation->notify(
                $assignment->assigned_by,
                'Invigilator accepted an assignment',
                $request->user()->name.' accepted to invigilate "'.$assignment->exam->exam_title.'".',
                'success',
                ['exam_id' => $assignment->exam_id, 'assignment_id' => $assignment->id],
            );
        }

        return $this->successResponse(
            $this->invigilation->assignmentPayload($assignment->fresh('teacher')),
            'Assignment accepted.',
        );
    }

    public function decline(Request $request, int $assignmentId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:1000',
        ]);

        $assignment = ExamInvigilator::query()
            ->whereKey($assignmentId)
            ->where('teacher_id', $request->user()->id)
            ->first();

        if (! $assignment) {
            return $this->notFoundResponse('Assignment not found.');
        }

        if ($assignment->status !== ExamInvigilator::STATUS_PENDING) {
            return $this->errorResponse('Only a pending assignment can be declined.', 409);
        }

        $assignment->update([
            'status' => ExamInvigilator::STATUS_DECLINED,
            'notes' => $validated['reason'] ?? $assignment->notes,
        ]);

        $this->invigilation->log($request->user(), 'assignment_declined', $assignment->id, 'Invigilator declined the assignment.', [
            'exam_id' => $assignment->exam_id,
            'reason' => $validated['reason'] ?? null,
        ]);

        if ($assignment->exam) {
            $this->invigilation->notify(
                $assignment->assigned_by,
                'Invigilator declined an assignment',
                $request->user()->name.' declined to invigilate "'.$assignment->exam->exam_title.'".',
                'warning',
                ['exam_id' => $assignment->exam_id, 'assignment_id' => $assignment->id],
            );
        }

        return $this->successResponse(
            $this->invigilation->assignmentPayload($assignment->fresh('teacher')),
            'Assignment declined.',
        );
    }

    /* ── student attendance ──────────────────────────────────── */

    public function attendance(Request $request, int $examId): JsonResponse
    {
        if (! $this->assignment($request, $examId)) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $records = ExamAttendance::query()
            ->where('exam_id', $examId)
            ->with('recorder:id,name')
            ->get()
            ->keyBy('student_id');

        $students = collect($this->students($examId))->map(function (array $student) use ($records) {
            $record = $records->get($student['id']);

            return $student + [
                'attendance' => $record ? [
                    'id' => $record->id,
                    'status' => $record->status,
                    'check_in_at' => $record->check_in_at?->toIso8601String(),
                    'check_out_at' => $record->check_out_at?->toIso8601String(),
                    'remarks' => $record->remarks,
                    'recorded_by' => $record->recorder?->name,
                    'recorded_at' => $record->updated_at?->toIso8601String(),
                ] : null,
            ];
        })->values();

        return $this->successResponse([
            'exam_id' => $examId,
            'students' => $students,
            'summary' => $this->invigilation->attendanceSummary($examId),
            'statuses' => ExamAttendance::STATUSES,
        ]);
    }

    /**
     * Record one student or many students at once. Repeating a student is an
     * update, never a duplicate row (unique exam_id + student_id).
     */
    public function saveAttendance(Request $request, int $examId): JsonResponse
    {
        if (! $this->assignment($request, $examId)) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $validated = $request->validate([
            'records' => 'required|array|min:1|max:500',
            'records.*.student_id' => 'required|integer|exists:users,id',
            'records.*.status' => 'required|in:'.implode(',', ExamAttendance::STATUSES),
            'records.*.check_in_at' => 'nullable|date',
            'records.*.check_out_at' => 'nullable|date',
            'records.*.remarks' => 'nullable|string|max:1000',
        ]);

        $roster = ExamStudent::query()
            ->where('exam_id', $examId)
            ->where('is_active', true)
            ->pluck('student_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $saved = 0;
        $rejected = [];

        DB::transaction(function () use ($validated, $examId, $roster, $request, &$saved, &$rejected) {
            foreach ($validated['records'] as $record) {
                $studentId = (int) $record['student_id'];

                if (! isset($roster[$studentId])) {
                    $rejected[] = ['student_id' => $studentId, 'reason' => 'Student is not registered for this examination.'];
                    continue;
                }

                $existing = ExamAttendance::query()
                    ->where('exam_id', $examId)
                    ->where('student_id', $studentId)
                    ->first();

                $payload = [
                    'status' => $record['status'],
                    'check_in_at' => $record['check_in_at'] ?? null,
                    'check_out_at' => $record['check_out_at'] ?? null,
                    'remarks' => $record['remarks'] ?? null,
                    'recorded_by' => $request->user()->id,
                ];

                if ($existing) {
                    $previousStatus = $existing->status;
                    $changed = $previousStatus !== $payload['status'];
                    $payload['corrected_at'] = $changed ? now() : $existing->corrected_at;
                    $existing->update($payload);

                    if ($changed) {
                        $this->invigilation->log($request->user(), 'attendance_corrected', $existing->id, 'Attendance status corrected.', [
                            'exam_id' => $examId,
                            'student_id' => $studentId,
                            'from' => $previousStatus,
                            'to' => $payload['status'],
                        ]);
                    }
                } else {
                    ExamAttendance::create($payload + ['exam_id' => $examId, 'student_id' => $studentId]);
                }

                $saved++;
            }
        });

        return $this->successResponse([
            'saved' => $saved,
            'rejected' => $rejected,
            'summary' => $this->invigilation->attendanceSummary($examId),
        ], 'Attendance saved.');
    }

    public function updateAttendance(Request $request, int $attendanceId): JsonResponse
    {
        $record = ExamAttendance::query()->with('exam')->find($attendanceId);

        if (! $record || ! $record->exam) {
            return $this->notFoundResponse('Attendance record not found.');
        }

        if (! $this->assignment($request, $record->exam_id)) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $validated = $request->validate([
            'status' => 'sometimes|in:'.implode(',', ExamAttendance::STATUSES),
            'check_in_at' => 'nullable|date',
            'check_out_at' => 'nullable|date',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $previousStatus = $record->status;
        $validated['recorded_by'] = $request->user()->id;

        if (isset($validated['status']) && $validated['status'] !== $previousStatus) {
            $validated['corrected_at'] = now();
        }

        $record->update($validated);

        $this->invigilation->log($request->user(), 'attendance_updated', $record->id, 'Attendance record updated.', [
            'exam_id' => $record->exam_id,
            'student_id' => $record->student_id,
            'from' => $previousStatus,
            'to' => $record->status,
        ]);

        return $this->successResponse([
            'record' => $record->fresh(),
            'summary' => $this->invigilation->attendanceSummary($record->exam_id),
        ], 'Attendance updated.');
    }

    public function exportAttendance(Request $request, int $examId): StreamedResponse|JsonResponse
    {
        if (! $this->assignment($request, $examId)) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $exam = $this->examOrNull($examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $rows = ExamAttendance::query()
            ->where('exam_id', $examId)
            ->with(['student:id,name,email', 'recorder:id,name'])
            ->orderBy('id')
            ->get();

        $filename = 'attendance-'.$examId.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Student ID', 'Student name', 'Email', 'Status', 'Check-in', 'Check-out', 'Remarks', 'Recorded by']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->student_id,
                    $row->student?->name,
                    $row->student?->email,
                    $row->status,
                    $row->check_in_at?->toDateTimeString(),
                    $row->check_out_at?->toDateTimeString(),
                    $row->remarks,
                    $row->recorder?->name,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /* ── incidents ───────────────────────────────────────────── */

    public function storeIncident(Request $request, int $examId): JsonResponse
    {
        $assignment = $this->assignment($request, $examId, true);
        if (! $assignment) {
            return $this->forbiddenResponse('Accept your assignment before reporting an incident for this examination.');
        }

        $exam = $this->examOrNull($examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $validated = $request->validate([
            'student_id' => 'nullable|integer|exists:users,id',
            'incident_type' => 'required|in:'.implode(',', ExamIncident::TYPES),
            'severity' => 'nullable|in:low,medium,high',
            'incident_datetime' => 'required|date|before_or_equal:now',
            'location' => 'nullable|string|max:255',
            'description' => 'required|string|min:10|max:5000',
            'observed_by_invigilator' => 'nullable|string|max:5000',
            'action_taken' => 'nullable|string|max:5000',
            'witnesses' => 'nullable|string|max:2000',
            'student_response' => 'nullable|string|max:5000',
            'additional_observations' => 'nullable|string|max:5000',
            'evidence' => 'nullable|array|max:5',
            'evidence.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ]);

        $incident = DB::transaction(function () use ($validated, $exam, $request) {
            $incident = ExamIncident::create([
                'reference' => 'INC-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'exam_id' => $exam->id,
                'student_id' => $validated['student_id'] ?? null,
                'invigilator_id' => $request->user()->id,
                'incident_type' => $validated['incident_type'],
                'severity' => $validated['severity'] ?? ExamIncident::SEVERITY_MEDIUM,
                'incident_datetime' => $validated['incident_datetime'],
                'location' => $validated['location'] ?? null,
                'description' => $validated['description'],
                'observed_by_invigilator' => $validated['observed_by_invigilator'] ?? null,
                'action_taken' => $validated['action_taken'] ?? null,
                'witnesses' => $validated['witnesses'] ?? null,
                'student_response' => $validated['student_response'] ?? null,
                'additional_observations' => $validated['additional_observations'] ?? null,
                'status' => ExamIncident::STATUS_SUBMITTED,
                'is_allegation_only' => true,
            ]);

            if ($request->hasFile('evidence')) {
                foreach ($request->file('evidence') as $file) {
                    $path = $file->store('exam-incidents/'.$incident->id, 'local');

                    ExamIncidentEvidence::create([
                        'incident_id' => $incident->id,
                        'uploaded_by' => $request->user()->id,
                        'file_path' => $path,
                        'original_filename' => $file->getClientOriginalName(),
                        'mime_type' => $file->getClientMimeType(),
                        'file_size' => $file->getSize(),
                    ]);
                }
            }

            return $incident;
        });

        $this->invigilation->notify(
            $exam->created_by,
            'New examination incident reported',
            $request->user()->name.' reported an incident ('.$incident->reference.') for "'.$exam->exam_title.'".',
            'warning',
            ['exam_id' => $exam->id, 'incident_id' => $incident->id, 'severity' => $incident->severity],
        );

        $this->invigilation->log($request->user(), 'incident_reported', $incident->id, 'Incident reported.', [
            'exam_id' => $exam->id,
            'reference' => $incident->reference,
            'type' => $incident->incident_type,
        ]);

        return $this->createdResponse(
            $this->invigilation->incidentPayload($incident->fresh()),
            'Incident reported. This is an allegation only; no mark or result was changed.',
        );
    }

    public function myIncidents(Request $request): JsonResponse
    {
        $query = ExamIncident::query()
            ->where('invigilator_id', $request->user()->id)
            ->with(['student:id,name,email', 'invigilator:id,name,email']);

        if ($request->filled('exam_id')) {
            $query->where('exam_id', (int) $request->query('exam_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $incidents = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        $incidents->getCollection()->transform(fn (ExamIncident $incident) => $this->invigilation->incidentPayload($incident));

        return $this->successResponse($incidents);
    }

    public function incident(Request $request, int $incidentId): JsonResponse
    {
        $incident = ExamIncident::query()->with('exam')->find($incidentId);

        if (! $incident || ! $incident->exam) {
            return $this->notFoundResponse('Incident not found.');
        }

        $user = $request->user();
        $allowed = (int) $incident->invigilator_id === (int) $user->id
            || $this->invigilation->isAdmin($user)
            || $this->invigilation->isExamOwner($user, $incident->exam);

        if (! $allowed) {
            return $this->forbiddenResponse('You cannot view this incident.');
        }

        return $this->successResponse($this->invigilation->incidentPayload($incident));
    }

    /** Download one evidence file after an authorization check. */
    public function evidence(Request $request, int $evidenceId): JsonResponse|StreamedResponse
    {
        $evidence = ExamIncidentEvidence::query()->with('incident.exam')->find($evidenceId);

        if (! $evidence || ! $evidence->incident || ! $evidence->incident->exam) {
            return $this->notFoundResponse('Evidence file not found.');
        }

        $incident = $evidence->incident;
        $user = $request->user();
        $allowed = (int) $evidence->uploaded_by === (int) $user->id
            || $this->invigilation->isAdmin($user)
            || $this->invigilation->isExamOwner($user, $incident->exam)
            || $this->invigilation->canSupervise($user, $incident->exam);

        if (! $allowed) {
            return $this->forbiddenResponse('You cannot download this evidence file.');
        }

        if (! Storage::disk('local')->exists($evidence->file_path)) {
            return $this->notFoundResponse('Evidence file is no longer available.');
        }

        $this->invigilation->log($user, 'evidence_downloaded', $evidence->id, 'Evidence file downloaded.', [
            'incident_id' => $incident->id,
        ]);

        return response()->streamDownload(
            fn () => print Storage::disk('local')->get($evidence->file_path),
            $evidence->original_filename,
            ['Content-Type' => $evidence->mime_type],
        );
    }

    /* ── supervision reports ─────────────────────────────────── */

    public function reportForm(Request $request, int $examId): JsonResponse
    {
        $assignment = $this->assignment($request, $examId);
        if (! $assignment) {
            return $this->forbiddenResponse('You are not assigned to invigilate this examination.');
        }

        $exam = $this->examOrNull($examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        $report = ExamInvigilatorReport::query()
            ->where('exam_id', $examId)
            ->where('invigilator_id', $request->user()->id)
            ->first();

        $incidents = ExamIncident::query()
            ->where('exam_id', $examId)
            ->where('invigilator_id', $request->user()->id)
            ->get()
            ->map(fn (ExamIncident $incident) => [
                'id' => $incident->id,
                'reference' => $incident->reference,
                'incident_type_label' => $incident->typeLabel(),
                'severity' => $incident->severity,
                'status' => $incident->status,
                'student_name' => $incident->student?->name,
            ])
            ->values();

        return $this->successResponse([
            'exam' => $this->invigilation->examPayload($exam),
            'assignment' => $this->invigilation->assignmentPayload($assignment),
            'attendance_summary' => $this->invigilation->attendanceSummary($examId),
            'incidents' => $incidents,
            'report' => $report ? $this->invigilation->reportPayload($report) : null,
            'can_submit' => ! $report,
        ]);
    }

    public function submitReport(Request $request, int $examId): JsonResponse
    {
        $assignment = $this->assignment($request, $examId, true);
        if (! $assignment) {
            return $this->forbiddenResponse('Accept your assignment before submitting a supervision report.');
        }

        $exam = $this->examOrNull($examId);
        if (! $exam) {
            return $this->notFoundResponse('Examination not found.');
        }

        if (ExamInvigilatorReport::query()->where('exam_id', $examId)->where('invigilator_id', $request->user()->id)->exists()) {
            return $this->errorResponse('A supervision report already exists for this examination. It cannot be replaced.', 409);
        }

        $validated = $request->validate([
            'conducted_successfully' => 'required|boolean',
            'had_interruptions' => 'nullable|boolean',
            'interruptions_note' => 'nullable|string|max:2000',
            'had_technical_problems' => 'nullable|boolean',
            'technical_issues' => 'nullable|string|max:2000',
            'instructions_followed' => 'nullable|boolean',
            'suspicious_activities' => 'nullable|boolean',
            'misconduct_reported' => 'nullable|boolean',
            'actual_start_time' => 'nullable|date',
            'actual_end_time' => 'nullable|date|after_or_equal:actual_start_time',
            'general_observations' => 'nullable|string|max:5000',
            'declaration_confirmed' => 'required|accepted',
        ]);

        $summary = $this->invigilation->attendanceSummary($examId);

        $report = ExamInvigilatorReport::create([
            'exam_id' => $examId,
            'invigilator_id' => $request->user()->id,
            'assignment_id' => $assignment->id,
            'total_registered' => $summary['total_registered'],
            'present_students' => $summary['present'],
            'absent_students' => $summary['absent'],
            'late_students' => $summary['late'],
            'excused_students' => $summary['excused'],
            'left_early_students' => $summary['left_early'],
            'conducted_successfully' => $validated['conducted_successfully'],
            'had_interruptions' => $validated['had_interruptions'] ?? false,
            'interruptions_note' => $validated['interruptions_note'] ?? null,
            'had_technical_problems' => $validated['had_technical_problems'] ?? false,
            'technical_issues' => $validated['technical_issues'] ?? null,
            'instructions_followed' => $validated['instructions_followed'] ?? true,
            'suspicious_activities' => $validated['suspicious_activities'] ?? false,
            'misconduct_reported' => $validated['misconduct_reported'] ?? false,
            'actual_start_time' => $validated['actual_start_time'] ?? null,
            'actual_end_time' => $validated['actual_end_time'] ?? null,
            'general_observations' => $validated['general_observations'] ?? null,
            'declaration_confirmed' => true,
            'status' => ExamInvigilatorReport::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $this->invigilation->log($request->user(), 'report_submitted', $report->id, 'Supervision report submitted.', [
            'exam_id' => $examId,
        ]);

        $this->invigilation->notify(
            $exam->created_by,
            'Supervision report submitted',
            $request->user()->name.' submitted a supervision report for "'.$exam->exam_title.'".',
            'success',
            ['exam_id' => $examId, 'report_id' => $report->id],
        );

        return $this->createdResponse(
            $this->invigilation->reportPayload($report->fresh()),
            'Supervision report submitted.',
        );
    }

    public function myReports(Request $request): JsonResponse
    {
        $reports = ExamInvigilatorReport::query()
            ->where('invigilator_id', $request->user()->id)
            ->with(['exam:id,exam_title', 'reviewer:id,name'])
            ->orderByDesc('id')
            ->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        $reports->getCollection()->transform(fn (ExamInvigilatorReport $report) => $this->invigilation->reportPayload($report));

        return $this->successResponse($reports);
    }
}
