<?php

use App\Http\Controllers\Api\V1\Admin\Telegram\DepartmentTelegramController;
use App\Http\Controllers\Api\V1\Admin\Telegram\TelegramNotificationController;
use App\Http\Controllers\Api\V1\Admin\Telegram\TelegramPostController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Telegram Routes - V1
|--------------------------------------------------------------------------
*/

Route::prefix('admin/telegram')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
    // Department Groups
    Route::get('/departments', [DepartmentTelegramController::class, 'index']);
    Route::post('/departments/{department}/settings', [DepartmentTelegramController::class, 'updateSettings']);
    Route::post('/departments/{department}/test', [DepartmentTelegramController::class, 'testConnection']);
    Route::post('/departments/{department}/send-now', [DepartmentTelegramController::class, 'sendNow']);

    // Daily Posts (Workflow A monitoring). Static segments must be
    // registered BEFORE the {post} wildcard routes or they are shadowed.
    Route::get('/posts', [TelegramPostController::class, 'index']);
    Route::get('/posts/preview', [TelegramPostController::class, 'preview']);
    Route::post('/posts/send-test', [TelegramPostController::class, 'sendTest']);
    Route::get('/posts/{post}', [TelegramPostController::class, 'show']);
    Route::post('/posts/{post}/retry', [TelegramPostController::class, 'retry']);

    // New Question Notification monitoring (Workflow B)
    Route::get('/notifications', [TelegramNotificationController::class, 'index']);
    Route::post('/notifications/{delivery}/retry', [TelegramNotificationController::class, 'retry']);
});
