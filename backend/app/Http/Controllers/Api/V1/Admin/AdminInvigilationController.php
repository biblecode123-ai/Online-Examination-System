<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\ExamIncident;
use App\Models\ExamIncidentReview;
use App\Models\ExamInvigilator;
use App\Models\ExamInvigilatorReport;
use App\Models\UserActivityLog;
use App\Services\Invigilation\InvigilationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Examination administrator oversight: all assignments, serious incidents,
 * disciplinary decisions and the supervision audit trail.
 */
class AdminInvigilationController extends BaseController
{
    public function __construct(private InvigilationService $invigilation)
    {
    }

    public function assignments(Request $request): JsonResponse
    {
        $query = ExamInvigilator::query()
            ->with(['teacher:id,name,email', 'exam:id,exam_title,created_by']);

        if ($request->filled('exam_id')) {
            $query->where('exam_id', (int) $request->query('exam_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('teacher_id')) {
            $query->where('teacher_id', (int) $request->query('teacher_id'));
        }

        $rows = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));

        $rows->getCollection()->transform(function (ExamInvigilator $row) {
            $payload = $this->invigilation->assignmentPayload($row);
            $payload['exam_title'] = $row->exam?->exam_title;
            $payload['report_status'] = ExamInvigilatorReport::query()
                ->where('exam_id', $row->exam_id)
                ->where('invigilator_id', $row->teacher_id)
                ->value('status');

            return $payload;
        });

        return $this->successResponse($rows);
    }

    public function incidents(Request $request): JsonResponse
    {
        $query = ExamIncident::query()->with(['student:id,name,email', 'invigilator:id,name,email', 'exam:id,exam_title']);

        if ($request->boolean('serious_only')) {
            $query->where(function ($inner) {
                $inner->where('severity', ExamIncident::SEVERITY_HIGH)
                    ->orWhere('status', ExamIncident::STATUS_FORWARDED);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('exam_id')) {
            $query->where('exam_id', (int) $request->query('exam_id'));
        }

        $incidents = $query->orderByDesc('id')->paginate(min(max((int) $request->query('per_page', 20), 1), 100));
        $incidents->getCollection()->transform(fn (ExamIncident $incident) => $this->invigilation->incidentPayload($incident));

        return $this->successResponse($incidents);
    }

    /**
     * Record the formal disciplinary decision. This is the only place a
     * decision is written, and it never edits marks or results.
     */
    public function decide(Request $request, int $incidentId): JsonResponse
    {
        $incident = ExamIncident::query()->with('exam')->find($incidentId);
        if (! $incident) {
            return $this->notFoundResponse('Incident not found.');
        }

        $validated = $request->validate([
            'decision' => 'required|in:no_action,warning,disqualify_attempt,referred_to_committee,other',
            'comments' => 'required|string|max:5000',
        ]);

        DB::transaction(function () use ($incident, $validated, $request) {
            $incident->update([
                'decision' => $validated['decision'],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'status' => $validated['decision'] === 'no_action'
                    ? ExamIncident::STATUS_DISMISSED
                    : ExamIncident::STATUS_RESOLVED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $validated['comments'],
            ]);

            ExamIncidentReview::create([
                'incident_id' => $incident->id,
                'reviewer_id' => $request->user()->id,
                'review_type' => ExamIncidentReview::TYPE_DECISION,
                'comments' => $validated['comments'],
                'decision' => $validated['decision'],
            ]);
        });

        $this->invigilation->log($request->user(), 'incident_decision', $incident->id, 'Disciplinary decision recorded.', [
            'exam_id' => $incident->exam_id,
            'decision' => $validated['decision'],
        ]);

        if ($incident->exam) {
            $this->invigilation->notify(
                $incident->exam->created_by,
                'Disciplinary decision recorded',
                'A decision was recorded for incident '.$incident->reference.'.',
                'info',
                ['incident_id' => $incident->id, 'exam_id' => $incident->exam_id],
            );
        }

        $this->invigilation->notify(
            $incident->invigilator_id,
            'Incident closed by administrator',
            'Incident '.$incident->reference.' was decided by an examination administrator.',
            'info',
            ['incident_id' => $incident->id],
        );

        return $this->successResponse($this->invigilation->incidentPayload($incident->fresh()), 'Decision recorded.');
    }

    /** Supervision audit trail (assignments, attendance, incidents, reports). */
    public function audit(Request $request): JsonResponse
    {
        $query = UserActivityLog::query()
            ->with('user:id,name')
            ->where('activity_type', 'like', 'invigilation.%')
            ->orderByDesc('id');

        if ($request->filled('reference_id')) {
            $query->where('reference_id', (int) $request->query('reference_id'));
        }

        $logs = $query->paginate(min(max((int) $request->query('per_page', 50), 1), 200));

        $logs->getCollection()->transform(fn (UserActivityLog $log) => [
            'id' => $log->id,
            'actor' => $log->user?->name,
            'activity_type' => $log->activity_type,
            'reference_id' => $log->reference_id,
            'description' => $log->description,
            'metadata' => $log->metadata,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return $this->successResponse($logs);
    }
}
