<?php

use App\Http\Controllers\Api\V1\Chapter\ChapterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Chapter Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::get('/chapters', [ChapterController::class, 'index']);
    Route::get('/chapters/course/{courseId}', [ChapterController::class, 'byCourse']);
    Route::get('/chapters/{id}', [ChapterController::class, 'show']);
    Route::post('/chapters', [ChapterController::class, 'store']);
    Route::put('/chapters/{id}', [ChapterController::class, 'update']);
    Route::delete('/chapters/{id}', [ChapterController::class, 'destroy']);
});
