<?php

use App\Http\Controllers\Api\V1\DeltaSync\DeltaSyncController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Delta Sync Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/exams/sync', [DeltaSyncController::class, 'syncExams']);
    Route::post('/competitions/sync', [DeltaSyncController::class, 'syncCompetitions']);
    Route::post('/submissions/sync', [DeltaSyncController::class, 'syncSubmissions']);
    Route::get('/sync/status', [DeltaSyncController::class, 'getSyncStatus']);
});
