<?php

use App\Http\Controllers\Api\V1\Question\PassageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Passage Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::get('/passages/list-all', [PassageController::class, 'listAll']);
    Route::get('/passages', [PassageController::class, 'index']);
    Route::post('/passages', [PassageController::class, 'store']);
    Route::get('/passages/{id}', [PassageController::class, 'show']);
    Route::put('/passages/{id}', [PassageController::class, 'update']);
    Route::delete('/passages/{id}', [PassageController::class, 'destroy']);
    Route::get('/passages/{id}/questions', [PassageController::class, 'getQuestions']);
});
