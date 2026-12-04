<?php

use App\Http\Controllers\Api\V1\Common\HomepageController;
use App\Http\Controllers\Api\V1\Common\PlatformStatsController;
use App\Http\Controllers\Api\V1\Common\UserActivityLogController;
use App\Http\Controllers\Api\V1\Common\NotificationController;
use App\Http\Controllers\Api\V1\Common\MilestoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Common Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- HEALTH CHECK ----------
Route::get('/health', function () {
    $startTime = microtime(true);
    try {
        $dbHealth = app('db.health')->getHealthStatus();
        $responseTime = round((microtime(true) - $startTime) * 1000, 2);
        return response()->json([
            'status' => $dbHealth['connected'] ? 'ok' : 'degraded',
            'timestamp' => now()->toIso8601String(),
            'response_time_ms' => $responseTime,
            'database' => [
                'connected' => $dbHealth['connected'],
                'connection' => $dbHealth['connection'],
            ],
            'services' => [
                'api' => 'running',
                'database' => $dbHealth['connected'] ? 'connected' : 'disconnected',
            ],
        ], $dbHealth['connected'] ? 200 : 503);
    } catch (\Exception $e) {
        return response()->json(['status' => 'ok', 'timestamp' => now()->toIso8601String(), 'message' => 'API is running']);
    }
});

// ---------- HOMEPAGE ----------
Route::get('/homepage', [HomepageController::class, 'index']);

// ---------- PLATFORM STATS (Public) ----------
Route::get('/platform-stats', [PlatformStatsController::class, 'index']);

// ---------- DEPT LIST (Public shorthand) ----------
Route::get('/dept-list', function () {
    return response()->json(
        \App\Models\Department::orderBy('name')
            ->with(['college', 'exams.category'])
            ->withCount('exams as exams_count')
            ->withCount('studyMaterials as materials_count')
            ->withCount('blueprints as blueprints_count')
            ->get()
    );
});

// ---------- PUBLIC DEPARTMENTS (with error handling) ----------
Route::get('/departments/public', function () {
    try {
        $departments = \App\Models\Department::orderBy('name')
            ->withCount('exams')
            ->get();
        foreach ($departments as $dept) {
            try { $dept->load('college'); } catch (\Exception $e) { \Log::warning('Failed to load college for department ' . $dept->id); }
        }
        return response()->json(['success' => true, 'data' => $departments]);
    } catch (\Exception $e) {
        \Log::error('Failed to fetch departments: ' . $e->getMessage());
        return response()->json(['success' => false, 'message' => 'Failed to load departments', 'error' => $e->getMessage()], 500);
    }
});

// ---------- GENERAL INFO ----------
Route::get('/general/info', [\App\Http\Controllers\Api\V1\Common\UserController::class, 'generalInfo']);

// ---------- PROTECTED COMMON ROUTES ----------
Route::middleware('auth:sanctum')->group(function () {
    // User Activity Logs
    Route::get('/user-activity-logs', [UserActivityLogController::class, 'index']);
    Route::post('/user-activity-logs', [UserActivityLogController::class, 'store']);
    Route::get('/user-activity-logs/recent', [UserActivityLogController::class, 'getRecent']);
    Route::get('/user-activity-logs/{id}', [UserActivityLogController::class, 'show']);
    Route::put('/user-activity-logs/{id}', [UserActivityLogController::class, 'update']);
    Route::delete('/user-activity-logs/{id}', [UserActivityLogController::class, 'destroy']);

    Route::get('/activities/recent', [UserActivityLogController::class, 'getRecent']);
    Route::get('/activities/student/{studentId}', [UserActivityLogController::class, 'getStudentLogs']);
    Route::get('/activities/type/{type}', [UserActivityLogController::class, 'getByType']);

    // Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::put('/notifications/{id}/mark-as-read', [NotificationController::class, 'markAsRead']);
    Route::put('/notifications/mark-all-as-read', [NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);

    // Milestones
    Route::get('/milestones', [MilestoneController::class, 'index']);
});
