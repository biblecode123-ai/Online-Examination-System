<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserActivityLogResource;
use App\Models\UserActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class UserActivityLogController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $query = UserActivityLog::with(['student']);

        // Filter by date range
        if ($request->has('start_date')) {
            $query->where('created_at', '>=', $request->start_date . ' 00:00:00');
        }
        if ($request->has('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // Filter by activity type
        if ($request->has('activity_type')) {
            $query->where('activity_type', $request->activity_type);
        }

        // Search by student name or email
        if ($request->has('query')) {
            $searchTerm = $request->get('query');
            $query->where(function($q) use ($searchTerm) {
                $q->whereHas('student', function($sq) use ($searchTerm) {
                    $sq->where('name', 'like', '%' . $searchTerm . '%')
                       ->orWhere('email', 'like', '%' . $searchTerm . '%');
                })->orWhere('description', 'like', '%' . $searchTerm . '%');
            });
        }

        $query->orderBy('created_at', 'desc');

        // Default to pagination unless explicitly requested otherwise
        $perPage = $request->get('per_page', 10);
        $activityLogs = $query->paginate($perPage);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:users,id',
            'activity_type' => 'required|in:login,logout,exam_started,exam_completed,exam_abandoned,question_answered,scholarship_viewed,scholarship_clicked,ad_clicked,telegram_quiz_answered,login,logout,exam_start,exam_submit,quiz_start,quiz_submit,profile_update,scholarship_view,exam_view,question_view,feedback_submit,registration',
            'activity_description' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:500',
            'reference_id' => 'nullable|integer',
            'ip_address' => 'nullable|ip',
            'user_agent' => 'nullable|string|max:500',
            'session_id' => 'nullable|string|max:255',
            'duration_seconds' => 'nullable|integer|min:0',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLog = UserActivityLog::create($request->all());
        return new UserActivityLogResource($activityLog);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $activityLog = UserActivityLog::with(['student'])->findOrFail($id);
        return new UserActivityLogResource($activityLog);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'sometimes|required|exists:users,id',
            'activity_type' => 'sometimes|required|in:login,logout,exam_started,exam_completed,exam_abandoned,question_answered,scholarship_viewed,scholarship_clicked,ad_clicked,telegram_quiz_answered,login,logout,exam_start,exam_submit,quiz_start,quiz_submit,profile_update,scholarship_view,exam_view,question_view,feedback_submit,registration',
            'activity_description' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:500',
            'reference_id' => 'nullable|integer',
            'ip_address' => 'nullable|ip',
            'user_agent' => 'nullable|string|max:500',
            'session_id' => 'nullable|string|max:255',
            'duration_seconds' => 'nullable|integer|min:0',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLog = UserActivityLog::findOrFail($id);
        $activityLog->update($request->all());
        
        return new UserActivityLogResource($activityLog);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $activityLog = UserActivityLog::findOrFail($id);
        $activityLog->delete();

        return response()->json(['message' => 'Student activity log deleted successfully']);
    }

    /**
     * Get activity logs for a specific student.
     *
     * @param  int  $studentId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getStudentLogs($studentId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLogs = UserActivityLog::where('user_id', $studentId)
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get current authenticated user's activity logs.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getMyLogs(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $user = $request->user();
        
        $activityLogs = UserActivityLog::where('user_id', $user->id)
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get activity logs by type.
     *
     * @param  string  $activityType
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getByType($activityType): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make(['activity_type' => $activityType], [
            'activity_type' => 'required|in:login,logout,exam_started,exam_completed,exam_abandoned,question_answered,scholarship_viewed,scholarship_clicked,ad_clicked,telegram_quiz_answered,login,logout,exam_start,exam_submit,quiz_start,quiz_submit,profile_update,scholarship_view,exam_view,question_view,feedback_submit,registration',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLogs = UserActivityLog::where('activity_type', $activityType)
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get activity logs by date range.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getByDateRange(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLogs = UserActivityLog::whereBetween('created_at', [
            $request->start_date,
            $request->end_date . ' 23:59:59'
        ])
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get recent activity logs.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getRecent(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $limit = $request->get('limit', 50);

        $activityLogs = UserActivityLog::with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate($limit);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get activity statistics.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getStatistics(Request $request): \Illuminate\Http\Response
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $query = UserActivityLog::query();

        if ($request->has('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        $totalActivities = $query->count();
        
        // Specific activity counts
        $examsStarted = (clone $query)->where(function($q) {
            $q->where('activity_type', 'like', '%exam_start%')
              ->orWhere('activity_type', 'like', '%exam_started%');
        })->count();

        $quizzesDone = (clone $query)->where(function($q) {
            $q->where('activity_type', 'like', '%quiz_submit%')
              ->orWhere('activity_type', 'like', '%quiz_complete%');
        })->count();

        $todayActivities = UserActivityLog::whereDate('created_at', today())->count();

        $activitiesByType = $query->select('activity_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('activity_type')
            ->paginate(10); // eager:ok

        $activitiesByStudent = $query->select('student_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['student:id,name'])
            ->groupBy('student_id')
            ->limit(10)
            ->paginate(10);

        $averageDuration = $query->whereNotNull('duration_seconds')->avg('duration_seconds');
        $totalDuration = $query->whereNotNull('duration_seconds')->sum('duration_seconds');

        return response()->json([
            'total_activities' => $totalActivities,
            'today_activities' => $todayActivities,
            'exams_started' => $examsStarted,
            'quizzes_done' => $quizzesDone,
            'activities_by_type' => $activitiesByType,
            'top_students_by_activity' => $activitiesByStudent,
            'duration_statistics' => [
                'average_duration_seconds' => round($averageDuration, 2),
                'total_duration_seconds' => $totalDuration,
                'average_duration_formatted' => $this->formatDuration($averageDuration),
                'total_duration_formatted' => $this->formatDuration($totalDuration),
            ],
        ]);
    }

    /**
     * Get student activity summary.
     *
     * @param  int  $studentId
     * @return \Illuminate\Http\Response
     */
    public function getStudentSummary($studentId): \Illuminate\Http\Response
    {
        $validator = Validator::make(['student_id' => $studentId], [
            'student_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $student = User::findOrFail($studentId);
        
        $baseQuery = UserActivityLog::where('user_id', $studentId);

        $aggregate = (clone $baseQuery)->selectRaw('
            COUNT(*) as total_activities,
            AVG(CASE WHEN duration_seconds IS NOT NULL THEN duration_seconds END) as average_duration,
            COALESCE(SUM(CASE WHEN duration_seconds IS NOT NULL THEN duration_seconds END), 0) as total_duration
        ')->first();

        $activitiesByType = (clone $baseQuery)
            ->select('activity_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('activity_type')
            ->get();

        $recentActivities = UserActivityLog::where('user_id', $studentId)
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->take(10)
            ->get();

        $totalActivities = $aggregate->total_activities;
        $averageDuration = $aggregate->average_duration;
        $totalDuration = $aggregate->total_duration;

        return response()->json([
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
            ],
            'summary' => [
                'total_activities' => $totalActivities,
                'activities_by_type' => $activitiesByType,
                'average_duration_seconds' => round($averageDuration, 2),
                'total_duration_seconds' => $totalDuration,
                'average_duration_formatted' => $this->formatDuration($averageDuration),
                'total_duration_formatted' => $this->formatDuration($totalDuration),
            ],
            'recent_activities' => UserActivityLogResource::collection($recentActivities),
        ]);
    }

    /**
     * Get current authenticated user's activity summary.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getMySummary(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        
        try {
            $baseQuery = UserActivityLog::where('user_id', $user->id);

            $aggregate = (clone $baseQuery)->selectRaw('
                COUNT(*) as total_activities,
                AVG(CASE WHEN duration_seconds IS NOT NULL THEN duration_seconds END) as average_duration,
                COALESCE(SUM(CASE WHEN duration_seconds IS NOT NULL THEN duration_seconds END), 0) as total_duration
            ')->first();

            $activitiesByType = (clone $baseQuery)
                ->select('activity_type')
                ->selectRaw('COUNT(*) as count')
                ->groupBy('activity_type')
                ->get();

            $recentActivities = UserActivityLog::where('user_id', $user->id)
                ->with(['student'])
                ->orderBy('created_at', 'desc')
                ->take(10)
                ->get();

            $totalActivities = $aggregate->total_activities;
            $averageDuration = $aggregate->average_duration;
            $totalDuration = $aggregate->total_duration;

            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_activities' => $totalActivities,
                        'activities_by_type' => $activitiesByType,
                        'average_duration_seconds' => round($averageDuration ?? 0, 2),
                        'total_duration_seconds' => $totalDuration ?? 0,
                        'average_duration_formatted' => $this->formatDuration($averageDuration),
                        'total_duration_formatted' => $this->formatDuration($totalDuration),
                    ],
                    'recent_activities' => UserActivityLogResource::collection($recentActivities),
                ],
                'message' => 'Your activity summary retrieved successfully'
            ]);
        } catch (\Exception $e) {
            \Log::error('Failed to fetch activity summary: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch activity summary',
            ], 500);
        }
    }

    /**
     * Search activity logs.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function search(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $activityLogs = UserActivityLog::where('activity_description', 'like', '%' . $request->query . '%')
            ->orWhereHas('student', function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->query . '%')
                    ->orWhere('email', 'like', '%' . $request->query . '%');
            })
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get activity logs by session.
     *
     * @param  string  $sessionId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getBySession($sessionId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $activityLogs = UserActivityLog::where('session_id', $sessionId)
            ->with(['student'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return UserActivityLogResource::collection($activityLogs);
    }

    /**
     * Get dashboard overview.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDashboardOverview(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $totalActivities = UserActivityLog::count();
        $todayActivities = UserActivityLog::whereDate('created_at', today())->count();
        $thisWeekActivities = UserActivityLog::whereBetween('created_at', [
            now()->startOfWeek(),
            now()->endOfWeek()
        ])->count();
        
        $activitiesByType = UserActivityLog::select('activity_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('activity_type')
            ->paginate(10); // eager:ok

        $recentActivities = UserActivityLog::with(['student'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        $activeStudentsToday = UserActivityLog::whereDate('created_at', today())
            ->distinct('student_id')
            ->count();

        return response()->json([
            'overview' => [
                'total_activities' => $totalActivities,
                'today_activities' => $todayActivities,
                'this_week_activities' => $thisWeekActivities,
                'active_students_today' => $activeStudentsToday,
            ],
            'activities_by_type' => $activitiesByType,
            'recent_activities' => UserActivityLogResource::collection($recentActivities),
        ]);
    }

    /**
     * Format duration in human readable format.
     *
     * @param  int  $seconds
     * @return string
     */
    private function formatDuration($seconds)
    {
        if (!$seconds) {
            return '0s';
        }

        if ($seconds < 60) {
            return round($seconds) . 's';
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $minutes . 'm ' . round($remainingSeconds) . 's';
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . 'h ' . $minutes . 'm';
        }
    }
    
    /**
     * Log an activity (helper method for other controllers).
     *
     * @param  int  $studentId
     * @param  string  $activityType
     * @param  string  $description
     * @param  int|null  $referenceId
     * @param  array|null  $metadata
     * @return \App\Models\UserActivityLog
     */
    public static function logActivity($studentId, $activityType, $description, $referenceId = null, $metadata = null)
    {
        return UserActivityLog::create([
            'student_id' => $studentId,
            'activity_type' => $activityType,
            'description' => $description,
            'reference_id' => $referenceId,
            'metadata' => $metadata,
        ]);
    }
}
