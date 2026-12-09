<?php

namespace App\Services\Invigilation;

use App\Models\Exam;
use App\Models\ExamAttendance;
use App\Models\ExamIncident;
use App\Models\ExamInvigilator;
use App\Models\ExamInvigilatorReport;
use App\Models\ExamStudent;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserActivityLog;
use Carbon\Carbon;

/**
 * Shared logic for the invigilation module.
 *
 * It reads the existing `exams` schedule (active_from / active_until / total_time),
 * the existing `exam_students` roster, and writes to the existing
 * `notifications` and `user_activity_logs` tables. It never touches attempts,
 * answers, scores or results.
 */
class InvigilationService
{
    /**
     * Scheduled window of an exam.
     *
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    public function examWindow(Exam $exam): array
    {
        $start = $exam->active_from ?: $exam->started_at;
        if (! $start) {
            return [null, null];
        }

        $start = Carbon::parse($start);
        $end = $exam->active_until
            ? Carbon::parse($exam->active_until)
            : $start->copy()->addMinutes((int) ($exam->total_time ?: 60));

        return [$start, $end];
    }

    public function windowsOverlap(Carbon $startA, Carbon $endA, Carbon $startB, Carbon $endB): bool
    {
        return $startA->lt($endB) && $startB->lt($endA);
    }

    /**
     * Other examinations this teacher already supervises whose window overlaps.
     */
    public function conflictsFor(User $teacher, Exam $exam, ?int $ignoreAssignmentId = null): array
    {
        [$start, $end] = $this->examWindow($exam);
        if (! $start || ! $end) {
            return [];
        }

        $rows = ExamInvigilator::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', [ExamInvigilator::STATUS_PENDING, ExamInvigilator::STATUS_ACCEPTED])
            ->where('exam_id', '!=', $exam->id)
            ->when($ignoreAssignmentId, fn ($query) => $query->whereKeyNot($ignoreAssignmentId))
            ->with('exam:id,exam_title,active_from,active_until,total_time,started_at')
            ->get();

        $conflicts = [];

        foreach ($rows as $row) {
            if (! $row->exam) {
                continue;
            }

            [$otherStart, $otherEnd] = $this->examWindow($row->exam);
            if (! $otherStart || ! $otherEnd) {
                continue;
            }

            if ($this->windowsOverlap($start, $end, $otherStart, $otherEnd)) {
                $conflicts[] = [
                    'assignment_id' => $row->id,
                    'exam_id' => $row->exam_id,
                    'exam_title' => $row->exam->exam_title,
                    'scheduled_start' => $otherStart->toIso8601String(),
                    'scheduled_end' => $otherEnd->toIso8601String(),
                    'status' => $row->status,
                ];
            }
        }

        return $conflicts;
    }

    public function isExamOwner(User $user, Exam $exam): bool
    {
        return (int) $exam->created_by === (int) $user->id;
    }

    public function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(['admin']);
    }

    /** The teacher's live assignment for an exam, if any. */
    public function assignmentFor(User $teacher, int $examId): ?ExamInvigilator
    {
        return ExamInvigilator::query()
            ->where('exam_id', $examId)
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', ExamInvigilator::ACTIVE_STATUSES)
            ->first();
    }

    /** True when the user may read the supervision workspace of this exam. */
    public function canSupervise(User $user, Exam $exam): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return ExamInvigilator::query()
            ->where('exam_id', $exam->id)
            ->where('teacher_id', $user->id)
            ->whereIn('status', ExamInvigilator::ACTIVE_STATUSES)
            ->exists();
    }

    /* ── payloads ────────────────────────────────────────────── */

    public function examPayload(Exam $exam): array
    {
        [$start, $end] = $this->examWindow($exam);
        $exam->loadMissing(['department:id,name', 'course:id,name,code', 'category:id,name,slug']);

        return [
            'id' => $exam->id,
            'exam_title' => $exam->exam_title,
            'description' => $exam->description,
            'category' => $exam->category
                ? ['id' => $exam->category->id, 'name' => $exam->category->name, 'slug' => $exam->category->slug]
                : null,
            'department' => $exam->department
                ? ['id' => $exam->department->id, 'name' => $exam->department->name]
                : null,
            'course' => $exam->course
                ? ['id' => $exam->course->id, 'name' => $exam->course->name, 'code' => $exam->course->code]
                : null,
            'lifecycle_status' => $exam->lifecycle_status,
            'is_active' => (bool) $exam->is_active,
            'scheduled_start' => $start?->toIso8601String(),
            'scheduled_end' => $end?->toIso8601String(),
            'started_at' => $exam->started_at ? Carbon::parse($exam->started_at)->toIso8601String() : null,
            'completed_at' => $exam->completed_at ? Carbon::parse($exam->completed_at)->toIso8601String() : null,
            'duration_minutes' => (int) $exam->total_time,
            'students_count' => ExamStudent::query()
                ->where('exam_id', $exam->id)
                ->where('is_active', true)
                ->count(),
            'created_by' => $exam->created_by,
        ];
    }

    public function assignmentPayload(ExamInvigilator $assignment): array
    {
        $teacher = $assignment->teacher;

        return [
            'id' => $assignment->id,
            'exam_id' => $assignment->exam_id,
            'teacher' => $teacher
                ? [
                    'id' => $teacher->id,
                    'name' => $teacher->name,
                    'email' => $teacher->email,
                    'department_id' => $teacher->department_id,
                    'staff_id' => (string) $teacher->id,
                ]
                : null,
            'role' => $assignment->role,
            'status' => $assignment->status,
            'assigned_by' => $assignment->assigned_by,
            'assigned_at' => $assignment->assigned_at?->toIso8601String(),
            'accepted_at' => $assignment->accepted_at?->toIso8601String(),
            'conflict_override' => (bool) $assignment->conflict_override,
            'notes' => $assignment->notes,
        ];
    }

    public function attendanceSummary(int $examId): array
    {
        $counts = ExamAttendance::query()
            ->where('exam_id', $examId)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $registered = ExamStudent::query()
            ->where('exam_id', $examId)
            ->where('is_active', true)
            ->count();

        $marked = (int) $counts->sum();

        return [
            'total_registered' => $registered,
            'present' => (int) ($counts[ExamAttendance::STATUS_PRESENT] ?? 0),
            'absent' => (int) ($counts[ExamAttendance::STATUS_ABSENT] ?? 0),
            'late' => (int) ($counts[ExamAttendance::STATUS_LATE] ?? 0),
            'excused' => (int) ($counts[ExamAttendance::STATUS_EXCUSED] ?? 0),
            'left_early' => (int) ($counts[ExamAttendance::STATUS_LEFT_EARLY] ?? 0),
            'unmarked' => max($registered - $marked, 0),
        ];
    }

    public function incidentPayload(ExamIncident $incident): array
    {
        $incident->loadMissing(['student:id,name,email', 'invigilator:id,name,email', 'evidence', 'reviews.reviewer:id,name']);

        return [
            'id' => $incident->id,
            'reference' => $incident->reference,
            'exam_id' => $incident->exam_id,
            'exam_title' => $incident->exam?->exam_title,
            'student' => $incident->student
                ? ['id' => $incident->student->id, 'name' => $incident->student->name, 'email' => $incident->student->email]
                : null,
            'invigilator' => $incident->invigilator
                ? ['id' => $incident->invigilator->id, 'name' => $incident->invigilator->name]
                : null,
            'incident_type' => $incident->incident_type,
            'incident_type_label' => $incident->typeLabel(),
            'severity' => $incident->severity,
            'incident_datetime' => $incident->incident_datetime?->toIso8601String(),
            'location' => $incident->location,
            'description' => $incident->description,
            'observed_by_invigilator' => $incident->observed_by_invigilator,
            'action_taken' => $incident->action_taken,
            'witnesses' => $incident->witnesses,
            'student_response' => $incident->student_response,
            'additional_observations' => $incident->additional_observations,
            'status' => $incident->status,
            'is_allegation_only' => (bool) $incident->is_allegation_only,
            'review_notes' => $incident->review_notes,
            'reviewed_at' => $incident->reviewed_at?->toIso8601String(),
            'forwarded_at' => $incident->forwarded_at?->toIso8601String(),
            'decision' => $incident->decision,
            'decided_at' => $incident->decided_at?->toIso8601String(),
            'created_at' => $incident->created_at?->toIso8601String(),
            'evidence' => $incident->evidence->map(fn ($file) => [
                'id' => $file->id,
                'name' => $file->original_filename,
                'mime_type' => $file->mime_type,
                'size_bytes' => $file->file_size,
                'uploaded_at' => $file->created_at?->toIso8601String(),
            ])->values()->all(),
            'reviews' => $incident->reviews->map(fn ($review) => [
                'id' => $review->id,
                'reviewer' => $review->reviewer?->name,
                'review_type' => $review->review_type,
                'comments' => $review->comments,
                'decision' => $review->decision,
                'created_at' => $review->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    public function reportPayload(ExamInvigilatorReport $report): array
    {
        $report->loadMissing(['invigilator:id,name,email', 'reviewer:id,name', 'exam:id,exam_title']);

        return [
            'id' => $report->id,
            'exam_id' => $report->exam_id,
            'exam_title' => $report->exam?->exam_title,
            'invigilator' => $report->invigilator
                ? ['id' => $report->invigilator->id, 'name' => $report->invigilator->name, 'email' => $report->invigilator->email]
                : null,
            'status' => $report->status,
            'attendance' => [
                'total_registered' => $report->total_registered,
                'present' => $report->present_students,
                'absent' => $report->absent_students,
                'late' => $report->late_students,
                'excused' => $report->excused_students,
                'left_early' => $report->left_early_students,
            ],
            'supervision' => [
                'conducted_successfully' => $report->conducted_successfully,
                'had_interruptions' => $report->had_interruptions,
                'interruptions_note' => $report->interruptions_note,
                'had_technical_problems' => $report->had_technical_problems,
                'technical_issues' => $report->technical_issues,
                'instructions_followed' => $report->instructions_followed,
                'suspicious_activities' => $report->suspicious_activities,
                'misconduct_reported' => $report->misconduct_reported,
            ],
            'actual_start_time' => $report->actual_start_time?->toIso8601String(),
            'actual_end_time' => $report->actual_end_time?->toIso8601String(),
            'general_observations' => $report->general_observations,
            'declaration_confirmed' => (bool) $report->declaration_confirmed,
            'submitted_at' => $report->submitted_at?->toIso8601String(),
            'reviewed_at' => $report->reviewed_at?->toIso8601String(),
            'reviewer' => $report->reviewer?->name,
            'review_comments' => $report->review_comments,
            'clarification_request' => $report->clarification_request,
            'clarification_requested_at' => $report->clarification_requested_at?->toIso8601String(),
            'acknowledged_at' => $report->acknowledged_at?->toIso8601String(),
            'incidents_count' => ExamIncident::query()->where('exam_id', $report->exam_id)->count(),
        ];
    }

    /* ── notifications + audit ───────────────────────────────── */

    public function notify(User|int|null $recipient, string $title, string $message, string $type = 'info', array $data = []): void
    {
        $userId = $recipient instanceof User ? $recipient->id : $recipient;
        if (! $userId) {
            return;
        }

        Notification::create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'data' => $data,
        ]);
    }

    public function notifyAdmins(string $title, string $message, string $type = 'warning', array $data = []): void
    {
        User::query()
            ->whereHas('role', fn ($query) => $query->where('slug', 'admin'))
            ->where('is_active', true)
            ->pluck('id')
            ->each(fn ($id) => $this->notify((int) $id, $title, $message, $type, $data));
    }

    public function log(User $actor, string $event, ?int $referenceId, string $description, array $meta = []): void
    {
        UserActivityLog::create([
            'user_id' => $actor->id,
            'activity_type' => 'invigilation.'.$event,
            'reference_id' => $referenceId,
            'description' => $description,
            'metadata' => $meta,
        ]);
    }
}
