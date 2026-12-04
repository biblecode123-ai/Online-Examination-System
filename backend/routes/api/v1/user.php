<?php

use App\Http\Controllers\Api\V1\Common\UserController;
use App\Http\Controllers\Api\V1\Common\UserActivityLogController;
use App\Http\Controllers\Api\V1\Device\DeviceTokenController;
use App\Http\Controllers\Api\V1\Device\EntitlementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| User Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [UserController::class, 'user']);
    Route::get('/user/telegram-link-code', [UserController::class, 'getTelegramLinkCode']);

    // Android client device registration (FcmTokenManager) + entitlements.
    // DeviceTokenController::store is rate-limited because the client retries.
    Route::post('/fcm-token', [DeviceTokenController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::get('/me/entitlements', [EntitlementController::class, 'index']);
});

// ---------- ADMIN USER MANAGEMENT ----------
// Read — encoder needs this for the dashboard
Route::middleware(['auth:sanctum', 'roles:admin,encoder'])->group(function () {
    Route::get('/admin/users', [UserController::class, 'index']);
    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/{id}', [UserController::class, 'show']);
});

// Write — admin only (encoder cannot create/edit/delete users)
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::post('/admin/users', [UserController::class, 'store']);
    Route::post('/users', [UserController::class, 'store']);
    Route::put('/users/{id}', [UserController::class, 'update']);
    Route::delete('/users/{id}', [UserController::class, 'destroy']);
    Route::post('/users/{id}/activate', [UserController::class, 'activate']);
    Route::post('/users/{id}/deactivate', [UserController::class, 'deactivate']);
});
