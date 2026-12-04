<?php

use App\Http\Controllers\Api\V1\Subscription\SubscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Subscription Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- USER SUBSCRIPTION ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/subscriptions/my', [SubscriptionController::class, 'mySubscription']);
});

// ---------- ADMIN SUBSCRIPTION ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/subscriptions', [SubscriptionController::class, 'index']);
    Route::get('/admin/users/{id}/subscriptions', [SubscriptionController::class, 'userSubscriptions']);
    Route::get('/admin/revenue', [SubscriptionController::class, 'revenue']);

    Route::post('/admin/users/{id}/make-premium', [SubscriptionController::class, 'makePremium']);
    Route::post('/admin/users/{id}/remove-premium', [SubscriptionController::class, 'removePremium']);
    Route::post('/admin/users/{id}/giveaway', [SubscriptionController::class, 'giveaway']);
    Route::post('/admin/users/{id}/extend-premium', [SubscriptionController::class, 'extendPremium']);
    Route::post('/admin/users/{id}/cancel-subscription', [SubscriptionController::class, 'cancelSubscription']);
});
