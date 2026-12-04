<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Intelligence\CompetitorController;
use App\Http\Controllers\Api\V1\Intelligence\IntelligenceController;

Route::prefix('market-intelligence')->group(function () {
    Route::get('/dashboard', [IntelligenceController::class, 'dashboard']);
    
    Route::apiResource('competitors', CompetitorController::class);
    
    Route::get('/social', [IntelligenceController::class, 'social']);
    Route::get('/social/{id}/metrics', [IntelligenceController::class, 'socialMetrics']);
    Route::get('/websites', [IntelligenceController::class, 'websites']);
    Route::get('/crawlers', [IntelligenceController::class, 'crawlers']);
    Route::post('/crawlers/trigger', [IntelligenceController::class, 'triggerCrawler']);
    Route::get('/insights', [IntelligenceController::class, 'insights']);
    Route::get('/reports', [IntelligenceController::class, 'reports']);
    Route::get('/alerts', [IntelligenceController::class, 'alerts']);
    Route::get('/settings', [IntelligenceController::class, 'settings']);
    Route::post('/settings', [IntelligenceController::class, 'updateSettings']);
});

// Direct route for backward compatibility with frontend
Route::apiResource('competitors', CompetitorController::class);
