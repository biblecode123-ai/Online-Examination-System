<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Leaderboard;
use App\Models\TelegramScholarshipNotification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Delta Sync Controller
 *
 * Provides efficient synchronization endpoints for mobile clients.
 * Implements delta sync pattern to minimize data transfer by only
 * returning records that have changed since the last sync.
 *
 * Endpoints:
 * - POST /api/exams/sync - Sync exams
 * - POST /api/competitions/sync - Sync competition leaderboard
 * - POST /api/submissions/sync - Sync exam submissions
 * - POST /api/notifications/sync - Sync notifications
 */
class DeltaSyncController extends Controller
{
    /**
     * Maximum number of records to return per sync category.
     */
    protected int $defaultLimit = 1000;

    /**
     * Sync Exams
     *
     * Returns exams that have been created, updated, or deleted
     * since the last sync timestamp.
     *
     *
     * @bodyParam last_sync string required The timestamp of the last sync (ISO 8601 format)
     * @bodyParam limit int optional Maximum records per category (default: 1000)
     *
     * @example Request:
     * {
     *     "last_sync": "2026-03-01T00:00:00Z",
     *     "limit": 500
     * }
     * @example Response:
     * {
     *     "success": true,
     *     "data": {
     *         "created": [
     *             {
     *                 "id": 1,
     *                 "exam_title": "Math Exam",
     *                 "category_id": 1,
     *                 "exam_type": "normal",
     *                 "total_time": 60,
     *                 "points_per_question": 1,
     *                 "created_by": 1,
     *                 "created_at": "2026-03-15T10:00:00Z",
     *                 "updated_at": "2026-03-15T10:00:00Z"
     *             }
     *         ],
     *         "updated": [
     *             {
     *                 "id": 2,
     *                 "exam_title": "Updated Science Exam",
     *                 "category_id": 2,
     *                 "exam_type": "normal",
     *                 "total_time": 45,
     *                 "points_per_question": 2,
     *                 "created_by": 1,
     *                 "created_at": "2026-03-10T10:00:00Z",
     *                 "updated_at": "2026-03-16T15:30:00Z"
     *             }
     *         ],
     *         "deleted": [3, 4, 5],
     *         "last_sync": "2026-03-18T12:00:00Z"
     *     },
     *     "message": "Exams synced successfully"
     * }
     */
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

        return response()->json([
            'success' => true,
            'data' => array_merge($deltaData, [
                'last_sync' => now()->toIso8601String(),
            ]),
            'message' => 'Exams synced successfully',
        ]);
    }

    /**
     * Sync Competitions (Leaderboard)
     *
     * Returns competition/leaderboard entries that have been created,
     * updated, or deleted since the last sync timestamp.
     *
     *
     * @bodyParam last_sync string required The timestamp of the last sync
     * @bodyParam limit int optional Maximum records per category
     * @bodyParam type string optional Filter by leaderboard_type (e.g., 'daily', 'weekly', 'all_time')
     */
    public function syncCompetitions(Request $request): JsonResponse
    {
        $request->validate([
            'last_sync' => 'required|date',
            'limit' => 'nullable|integer|min:1|max:5000',
            'type' => 'nullable|string',
        ]);

        $lastSync = Carbon::parse($request->input('last_sync'));
        $limit = $request->input('limit', $this->defaultLimit);
        $type = $request->input('type');

        $leaderboard = new Leaderboard();

        // Apply type filter if provided
        $query = Leaderboard::where('id', '>', 0);
        if ($type) {
            $query->where('leaderboard_type', $type);
        }

        $created = $leaderboard->getCreatedRecords($lastSync, $limit);
        $updated = $leaderboard->getUpdatedRecords($lastSync, $limit);
        $deleted = $leaderboard->getDeletedRecords($lastSync, $limit);

        return response()->json([
            'success' => true,
            'data' => [
                'created' => $created,
                'updated' => $updated,
                'deleted' => $deleted,
                'last_sync' => now()->toIso8601String(),
            ],
            'message' => 'Competitions synced successfully',
        ]);
    }

    /**
     * Sync Submissions (Exam Attempts)
     *
     * Returns exam submissions (attempts) that have been created,
     * updated, or deleted since the last sync timestamp.
     *
     *
     * @bodyParam last_sync string required The timestamp of the last sync
     * @bodyParam limit int optional Maximum records per category
     * @bodyParam student_id int optional Filter by student ID
     * @bodyParam status string optional Filter by status (completed, in_progress, etc.)
     */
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

        // Build base query with optional filters
        $query = ExamAttempt::query();
        if ($studentId) {
            $query->where('user_id', $studentId);
        }
        if ($status) {
            $query->where('status', $status);
        }

        // Get IDs that match filters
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

        return response()->json([
            'success' => true,
            'data' => [
                'created' => $created,
                'updated' => $updated,
                'deleted' => $deleted,
                'last_sync' => now()->toIso8601String(),
            ],
            'message' => 'Submissions synced successfully',
        ]);
    }

    /**
     * Sync Notifications
     *
     * Returns notifications (scholarship notifications) that have been
     * created, updated, or deleted since the last sync timestamp.
     *
     *
     * @bodyParam last_sync string required The timestamp of the last sync
     * @bodyParam limit int optional Maximum records per category
     * @bodyParam student_id int optional Filter by student ID
     */
    public function syncNotifications(Request $request): JsonResponse
    {
        $request->validate([
            'last_sync' => 'required|date',
            'limit' => 'nullable|integer|min:1|max:5000',
            'student_id' => 'nullable|integer|exists:users,id',
        ]);

        $lastSync = Carbon::parse($request->input('last_sync'));
        $limit = $request->input('limit', $this->defaultLimit);
        $studentId = $request->input('student_id');

        $notification = new TelegramScholarshipNotification();

        // Build base query with optional filters
        $query = TelegramScholarshipNotification::query();
        if ($studentId) {
            $query->where('student_id', $studentId);
        }

        // Get IDs that match filters
        $filteredIds = $query->pluck('id')->toArray();

        $created = collect($notification->getCreatedRecords($lastSync, $limit))
            ->filter(fn ($item) => in_array($item['id'], $filteredIds))
            ->values()
            ->toArray();

        $updated = collect($notification->getUpdatedRecords($lastSync, $limit))
            ->filter(fn ($item) => in_array($item['id'], $filteredIds))
            ->values()
            ->toArray();

        $deleted = $notification->getDeletedRecords($lastSync, $limit);

        return response()->json([
            'success' => true,
            'data' => [
                'created' => $created,
                'updated' => $updated,
                'deleted' => $deleted,
                'last_sync' => now()->toIso8601String(),
            ],
            'message' => 'Notifications synced successfully',
        ]);
    }

    /**
     * Get sync status
     *
     * Returns the current state of data for each syncable module.
     * Useful for initial sync or when client has no last_sync timestamp.
     */
    public function getSyncStatus(Request $request): JsonResponse
    {
        $studentId = $request->user()?->id;

        return response()->json([
            'success' => true,
            'data' => [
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
                'notifications' => [
                    'total' => $studentId
                        ? TelegramScholarshipNotification::where('student_id', $studentId)->count()
                        : TelegramScholarshipNotification::count(),
                    'latest_update' => TelegramScholarshipNotification::max('updated_at'),
                ],
                'server_time' => now()->toIso8601String(),
            ],
            'message' => 'Sync status retrieved successfully',
        ]);
    }
}
