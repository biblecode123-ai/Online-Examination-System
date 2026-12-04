<?php

use App\Http\Controllers\Api\V1\Department\DepartmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Department Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/departments', [DepartmentController::class, 'index']);
Route::get('/departments/list-all', [DepartmentController::class, 'listAll']);
Route::get('/departments/{id}/premium-eligibility', [DepartmentController::class, 'premiumEligibility']);
Route::get('/departments/{id}', [DepartmentController::class, 'show']);
Route::get('/colleges/{id}/departments', [DepartmentController::class, 'indexByCollege']);

// ---------- ADMIN ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::post('/departments', [DepartmentController::class, 'store']);
    Route::put('/departments/{id}', [DepartmentController::class, 'update']);
    Route::delete('/departments/{id}', [DepartmentController::class, 'destroy']);
});
