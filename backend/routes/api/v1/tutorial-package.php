<?php

use App\Http\Controllers\Api\V1\Tutorial\TutorialPackageController;
use App\Http\Controllers\Api\V1\Tutorial\TutorialStudentsAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tutorial Package Routes - V1
|
| The Tutorial Package is a department-focused subscription plan. Purchase
| reuses the existing payment flow; department scope is resolved from the
| authenticated user only.
|--------------------------------------------------------------------------
*/

// ---------- STUDENT ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/tutorial-package', [TutorialPackageController::class, 'show']);
    Route::post('/tutorial-package/purchase', [TutorialPackageController::class, 'purchase']);
    Route::get('/tutorial-package/department-exams', [TutorialPackageController::class, 'departmentExams']);
});

// ---------- ADMIN (CMS) ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/tutorial-students', [TutorialStudentsAdminController::class, 'index']);
    Route::get('/admin/tutorial-students/analytics', [TutorialStudentsAdminController::class, 'analytics']);
});
