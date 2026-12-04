<?php

use App\Http\Controllers\Api\V1\AI\AIProviderController;
use App\Http\Controllers\Api\V1\AI\AIApiKeyController;
use App\Http\Controllers\Api\V1\AI\AIFeatureRouteController;
use App\Http\Controllers\Api\V1\AI\AIPromptTemplateController;
use App\Http\Controllers\Api\V1\AI\AIAnalyticsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI Management Routes - V1 (Super Admin only)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin/ai')->group(function () {

    // ─── AI Providers ─────────────────────────────────────────
    Route::get('/providers', [AIProviderController::class, 'index']);
    Route::get('/providers/{id}', [AIProviderController::class, 'show']);
    Route::put('/providers/{id}', [AIProviderController::class, 'update']);
    Route::post('/providers/{id}/toggle', [AIProviderController::class, 'toggle']);
    Route::post('/providers/{id}/test-connection', [AIProviderController::class, 'testConnection']);
    Route::post('/providers/{id}/health-check', [AIProviderController::class, 'healthCheck']);
    Route::post('/providers/health-check-all', [AIProviderController::class, 'healthCheckAll']);

    // ─── API Keys ────────────────────────────────────────────
    Route::get('/providers/{providerId}/keys', [AIApiKeyController::class, 'index']);
    Route::post('/keys', [AIApiKeyController::class, 'store']);
    Route::put('/keys/{id}', [AIApiKeyController::class, 'update']);
    Route::delete('/keys/{id}', [AIApiKeyController::class, 'destroy']);
    Route::post('/keys/{id}/toggle', [AIApiKeyController::class, 'toggle']);
    Route::post('/keys/{id}/test', [AIApiKeyController::class, 'test']);

    // ─── Feature Routes ──────────────────────────────────────
    Route::get('/feature-routes', [AIFeatureRouteController::class, 'index']);
    Route::get('/feature-routes/{id}', [AIFeatureRouteController::class, 'show']);
    Route::post('/feature-routes', [AIFeatureRouteController::class, 'store']);
    Route::put('/feature-routes/{id}', [AIFeatureRouteController::class, 'update']);
    Route::delete('/feature-routes/{id}', [AIFeatureRouteController::class, 'destroy']);
    Route::post('/feature-routes/{id}/toggle', [AIFeatureRouteController::class, 'toggle']);

    // ─── Prompt Templates ───────────────────────────────────
    Route::get('/prompts', [AIPromptTemplateController::class, 'index']);
    Route::get('/prompts/{id}', [AIPromptTemplateController::class, 'show']);
    Route::post('/prompts', [AIPromptTemplateController::class, 'store']);
    Route::put('/prompts/{id}', [AIPromptTemplateController::class, 'update']);
    Route::delete('/prompts/{id}', [AIPromptTemplateController::class, 'destroy']);
    Route::post('/prompts/{id}/toggle', [AIPromptTemplateController::class, 'toggle']);

    // ─── Analytics ─────────────────────────────────────────
    Route::get('/analytics/dashboard', [AIAnalyticsController::class, 'dashboard']);
    Route::get('/analytics/logs', [AIAnalyticsController::class, 'logs']);
    Route::post('/cache/clear', [AIAnalyticsController::class, 'clearCache']);
});
