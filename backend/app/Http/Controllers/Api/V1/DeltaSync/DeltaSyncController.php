<?php

namespace App\Http\Controllers\Api\V1\DeltaSync;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Leaderboard;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeltaSyncController extends BaseController
{
    protected int $defaultLimit = 1000;

    public function syncExams(Request $request): JsonResponse
    {
        $request->validate([
            'last_sync' => 'required|date',
            'limit' => 'nullable|integer|min:1|max:5000',
        ]);

        $lastSync = Carbon::parse($request->input('last_sync'));
        $limit = $request->input('limit', $this->defaultLimit);

        $exam = new Exam();
        $deltaData = $exam->deltaSync($lastSync, $limit);

        return $this->successResponse(
            array_merge($deltaData, [
                'last_sync' => now()->toIso8601String(),
            ]),
            'Exams synced successfully'
        );
    }

    public function syncCompetitions(Request $request): JsonResponse
    {
        $request->validate([
            'last_sync' => 'required|date',
            'limit' => 'nullable|integer|min:1|max:5000',
            'type' => 'nullable|string',
        ]);

        $lastSync = Carbon::parse($request->input('last_sync'));
        $limit = $request->input('limit', $this->defaultLimit);

        $leaderboard = new Leaderboard();

        $created = $leaderboard->getCreatedRecords($lastSync, $limit);
        $updated = $leaderboard->getUpdatedRecords($lastSync, $limit);
        $deleted = $leaderboard->getDeletedRecords($lastSync, $limit);

        return $this->successResponse([
            'created' => $created,
            'updated' => $updated,
            'deleted' => $deleted,
            'last_sync' => now()->toIso8601String(),
        ], 'Competitions synced successfully');
    }

    public function syncSubmissions(Request $request): JsonResponse
    {
        $request->validate([
            'last_sync' => 'required|date',
            'limit' => 'nullable|integer|min:1|max:5000',
            'student_id' => 'nullable|integer|exists:users,id',
            'status' => 'nullable|string',
        ]);

        $lastSync = Carbon::parse($request->input('last_sync'));
        $limit = $request->input('limit', $this->defaultLimit);
        $studentId = $request->input('student_id');
        $status = $request->input('status');

        $attempt = new ExamAttempt();

        $query = ExamAttempt::query();
        if ($studentId) {
            $query->where('user_id', $studentId);
        }
        if ($status) {
            $query->where('status', $status);
        }

        $filteredIds = $query->pluck('id')->toArray();

        $created = collect($attempt->getCreatedRecords($lastSync, $limit))
            ->filter(fn ($item) => in_array($item['id'], $filteredIds))
            ->values()
            ->toArray();

        $updated = collect($attempt->getUpdatedRecords($lastSync, $limit))
            ->filter(fn ($item) => in_array($item['id'], $filteredIds))
            ->values()
            ->toArray();

        $deleted = $attempt->getDeletedRecords($lastSync, $limit);

        return $this->successResponse([
            'created' => $created,
            'updated' => $updated,
            'deleted' => $deleted,
            'last_sync' => now()->toIso8601String(),
        ], 'Submissions synced successfully');
    }

    public function getSyncStatus(Request $request): JsonResponse
    {
        $studentId = $request->user()?->id;

        return $this->successResponse([
            'exams' => [
                'total' => Exam::count(),
                'latest_update' => Exam::max('updated_at'),
            ],
            'competitions' => [
                'total' => Leaderboard::count(),
                'latest_update' => Leaderboard::max('updated_at'),
            ],
            'submissions' => [
                'total' => $studentId
                    ? ExamAttempt::where('user_id', $studentId)->count()
                    : ExamAttempt::count(),
                'latest_update' => ExamAttempt::max('updated_at'),
            ],
            'server_time' => now()->toIso8601String(),
        ], 'Sync status retrieved successfully');
    }
}
