<?php

use App\Http\Controllers\Api\V1\Leaderboard\LeaderboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Leaderboard Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'roles:admin,encoder,student,teacher'])->group(function () {
    Route::get('/leaderboard', [LeaderboardController::class, 'index']);
    Route::get('/leaderboard/daily', [LeaderboardController::class, 'getDailyLeaderboard']);
    Route::get('/leaderboard/weekly', [LeaderboardController::class, 'getWeeklyLeaderboard']);
    Route::get('/leaderboard/monthly', [LeaderboardController::class, 'getMonthlyLeaderboard']);
    Route::get('/leaderboard/yearly', [LeaderboardController::class, 'getYearlyLeaderboard']);
    Route::get('/leaderboard/all-time', [LeaderboardController::class, 'getAllTimeLeaderboard']);
    Route::get('/leaderboard/lifetime', [LeaderboardController::class, 'getAllTimeLeaderboard']);
    Route::get('/leaderboard/exam/{examId}', [LeaderboardController::class, 'getExamLeaderboard']);
    Route::get('/leaderboard/user/{userId}', [LeaderboardController::class, 'getUserPositions']);
    Route::get('/leaderboard/top', [LeaderboardController::class, 'getTopPerformers']);
    Route::get('/leaderboard/{id}', [LeaderboardController::class, 'show']);

    Route::get('/leaderboard/quiz/category/{categoryId}', [LeaderboardController::class, 'getQuizCategoryLeaderboard']);
    Route::get('/leaderboard/quiz/slug/{slug}', [LeaderboardController::class, 'getQuizLeaderboardBySlug']);
    Route::get('/leaderboard/quiz/category/{categoryId}/user/{userId}', [LeaderboardController::class, 'getUserQuizRank']);
});
