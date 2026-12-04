<?php

use App\Http\Controllers\Api\V1\Subscription\PlanController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Plan Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/plans', [PlanController::class, 'index']);

// ---------- ADMIN ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/subscription-plans', [PlanController::class, 'adminIndex']);
    Route::post('/admin/subscription-plans', [PlanController::class, 'store']);
    Route::put('/admin/subscription-plans/{id}', [PlanController::class, 'update']);
    Route::delete('/admin/subscription-plans/{id}', [PlanController::class, 'destroy']);
});
