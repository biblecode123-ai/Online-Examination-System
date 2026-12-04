<?php

use App\Http\Controllers\Api\V1\College\CollegeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| College Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/colleges', [CollegeController::class, 'index']);
Route::get('/colleges/list-all', [CollegeController::class, 'listAll']);
Route::get('/colleges/{id}', [CollegeController::class, 'show']);

// ---------- ADMIN ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::post('/colleges', [CollegeController::class, 'store']);
    Route::put('/colleges/{id}', [CollegeController::class, 'update']);
    Route::delete('/colleges/{id}', [CollegeController::class, 'destroy']);
});
