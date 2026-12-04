<?php

use App\Http\Controllers\Api\V1\Topic\TopicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Topic Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/topics', [TopicController::class, 'index']);
Route::get('/topics/chapter/{chapterId}', [TopicController::class, 'byChapter']);
Route::get('/topics/grouped', [TopicController::class, 'getGrouped']);
Route::get('/topics/{id}', [TopicController::class, 'show']);

// ---------- MULTI-ROLE (admin, encoder, teacher) ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::post('/topics', [TopicController::class, 'store']);
    Route::put('/admin/topics/{id}', [TopicController::class, 'update']);
    Route::delete('/admin/topics/{id}', [TopicController::class, 'destroy']);

    Route::get('/topics/with-many-questions', [TopicController::class, 'getTopicsWithManyQuestions']);
    Route::get('/topics/{id}/questions', [TopicController::class, 'getTopicWithQuestions']);
    Route::get('/topics/search', [TopicController::class, 'search']);
    Route::get('/topics/active', [TopicController::class, 'getActive']);
    Route::get('/topics/difficulty/{difficulty}', [TopicController::class, 'getByDifficulty']);
    Route::get('/topics/has-questions', [TopicController::class, 'getTopicsWithQuestions']);
    Route::get('/topics/dashboard', [TopicController::class, 'getDashboardOverview']);
    Route::get('/topics/category/{categoryId}', [TopicController::class, 'getByCategory']);
    Route::get('/topics/statistics', [TopicController::class, 'getStatistics']);
});
