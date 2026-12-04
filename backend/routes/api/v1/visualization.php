<?php

use App\Http\Controllers\Api\V1\Visualization\VisualizationController;
use Illuminate\Support\Facades\Route;

// AI-powered visualization endpoints — heavy calls, strict rate limit (10 req/min)
Route::prefix('visualization')->group(function () {
    Route::post('/question/{id}/generate', [VisualizationController::class, 'generateForQuestion'])
        ->middleware('throttle:ai');
});

Route::middleware(['auth:sanctum'])->prefix('visualization')->group(function () {
    Route::get('/question/{id}', [VisualizationController::class, 'getByQuestion']);
    Route::post('/question/{id}/regenerate', [VisualizationController::class, 'regenerateForQuestion'])
        ->middleware('throttle:ai');
    Route::delete('/question/{id}', [VisualizationController::class, 'deleteForQuestion']);

    Route::post('/batch-generate', [VisualizationController::class, 'batchGenerate'])
        ->middleware('throttle:ai');

    Route::post('/exam/{examId}/generate', [VisualizationController::class, 'generateForExam'])
        ->middleware('throttle:ai');
    Route::post('/chapter/{chapterId}/generate', [VisualizationController::class, 'generateForChapter'])
        ->middleware('throttle:ai');
    Route::post('/subject/{courseId}/generate', [VisualizationController::class, 'generateForSubject'])
        ->middleware('throttle:ai');

    Route::post('/import/{documentId}', [VisualizationController::class, 'generateForImport'])
        ->middleware('throttle:ai');
});
