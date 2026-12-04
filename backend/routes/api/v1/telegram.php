<?php

use App\Http\Controllers\Api\V1\Telegram\StudentTelegramPreferenceController;
use App\Http\Controllers\Api\V1\Telegram\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Telegram Routes - V1
|--------------------------------------------------------------------------
*/

Route::post('/telegram/webhook', [TelegramWebhookController::class, 'handleWebhook']);
Route::get('/telegram/set-webhook', [TelegramWebhookController::class, 'setWebhook']);

// Student notification preference (Workflow B) — authenticated.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/telegram/notification-preference', [StudentTelegramPreferenceController::class, 'show']);
    Route::patch('/telegram/notification-preference', [StudentTelegramPreferenceController::class, 'update']);
});
