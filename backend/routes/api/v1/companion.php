<?php

use App\Http\Controllers\Api\V1\Companion\CompanionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Companion Routes - V1 (Companion Exposure phase)
|--------------------------------------------------------------------------
|
| Student-facing exam-companion surface. All endpoints derive from
| existing tables (exam_attempts, student_answers, blueprints,
| user_activity_logs) — no new data model.
|
*/

Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    // Daily companion payload for the Home "Today" card.
    Route::get('/companion/today', [CompanionController::class, 'today']);

    // Server-derived progress summary + blueprint intelligence.
    Route::get('/progress/overview', [CompanionController::class, 'overview']);
    Route::get('/progress/blueprint/{departmentId}', [CompanionController::class, 'blueprint'])
        ->whereNumber('departmentId');

    // Mistake practice set (answer keys stripped).
    Route::get('/practice/mistakes', [CompanionController::class, 'mistakes']);

    // Peer leaderboards scoped to department / university.
    Route::get('/leaderboard/department/{id}', [CompanionController::class, 'departmentLeaderboard'])
        ->whereNumber('id');
    Route::get('/leaderboard/university/{id}', [CompanionController::class, 'universityLeaderboard'])
        ->whereNumber('id');

    // Lightweight daily app-open event (feeds retention + streaks).
    Route::post('/activity/ping', [CompanionController::class, 'ping'])
        ->middleware('throttle:10,1');
});
