<?php

use App\Http\Controllers\Api\V1\AI\AIExplanationController;
use App\Http\Controllers\Api\V1\AI\AIContentReadinessController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/ai/explain-question', [AIExplanationController::class, 'explainQuestion']);
});

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::get('/questions/{id}/content-analysis', [AIContentReadinessController::class, 'contentAnalysis']);
    Route::post('/questions/{id}/ai-improve', [AIContentReadinessController::class, 'aiImprove']);
    Route::post('/questions/bulk-categorize', [AIContentReadinessController::class, 'bulkCategorize']);

    Route::post('/content-readiness/ai-scan', [AIContentReadinessController::class, 'scan']);
});

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::get('/ai-suggestions', [AIContentReadinessController::class, 'index']);
    Route::post('/ai-suggestions/{id}/approve', [AIContentReadinessController::class, 'approve']);
    Route::post('/ai-suggestions/{id}/reject', [AIContentReadinessController::class, 'reject']);
});
