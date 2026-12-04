<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Reading\ReadingSessionController;

Route::middleware('auth:sanctum')->prefix('reading-session')->group(function () {
    Route::post('/start', [ReadingSessionController::class, 'start']);
    Route::post('/{id}/heartbeat', [ReadingSessionController::class, 'heartbeat']);
    Route::post('/{id}/end', [ReadingSessionController::class, 'end']);
});
