<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Subtopic\SubtopicController;

Route::prefix('subtopics')->group(function () {
    Route::get('/', [SubtopicController::class, 'index']);
    Route::get('/{id}', [SubtopicController::class, 'show']);
    Route::get('/topic/{topicId}', [SubtopicController::class, 'byTopic']);

    Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
        Route::post('/', [SubtopicController::class, 'store']);
        Route::put('/{id}', [SubtopicController::class, 'update']);
        Route::delete('/{id}', [SubtopicController::class, 'destroy']);
    });
});
