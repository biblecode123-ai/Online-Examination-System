<?php

use App\Http\Controllers\Api\AdaptiveLearningController;
use App\Http\Controllers\Api\MasteryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Study Mastery & Adaptive Learning Routes - V1
|--------------------------------------------------------------------------
|
| The student frontend calls /study-mastery/* and /study-adaptive/* on the
| v1 base URL; previously these existed only on the legacy /api mount, so
| every call returned 404. Same controllers, same contract — just reachable
| from v1 now.
|
*/

Route::middleware('auth:sanctum')->group(function () {
    // Mastery tracking (MasteryEngineService -> student_mastery_profiles)
    Route::get('study-mastery/profile', [MasteryController::class, 'profile']);
    Route::get('study-mastery/by-course', [MasteryController::class, 'byCourse']);
    Route::get('study-mastery/by-topic', [MasteryController::class, 'byTopic']);
    Route::post('study-mastery/calculate', [MasteryController::class, 'calculate']);

    // Adaptive learning loop (AdaptiveLearningService)
    Route::get('study-adaptive/sessions', [AdaptiveLearningController::class, 'sessions']);
    Route::get('study-adaptive/summary', [AdaptiveLearningController::class, 'summary']);
    Route::post('study-adaptive/process-quiz/{quizId}', [AdaptiveLearningController::class, 'processQuiz']);
    Route::post('study-adaptive/start/{questionId}', [AdaptiveLearningController::class, 'startSession']);
    Route::post('study-adaptive/retry/{sessionId}', [AdaptiveLearningController::class, 'submitRetry']);
});
