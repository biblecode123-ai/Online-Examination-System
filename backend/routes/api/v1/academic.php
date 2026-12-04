<?php

use App\Http\Controllers\Api\V1\Academic\AcademicExamAssignmentController;
use App\Http\Controllers\Api\V1\Academic\AcademicLevelController;
use App\Http\Controllers\Api\V1\Academic\AcademicSectionController;
use App\Http\Controllers\Api\V1\Academic\AcademicSettingsController;
use App\Http\Controllers\Api\V1\Academic\StudentEnrollmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Academic Organization Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC / AUTHENTICATED ----------
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/academic/settings', [AcademicSettingsController::class, 'show']);

    Route::get('/academic/levels', [AcademicLevelController::class, 'index']);
    Route::get('/academic/levels/{academicLevel}', [AcademicLevelController::class, 'show']);
    Route::get('/academic/sections', [AcademicSectionController::class, 'index']);
    Route::get('/academic/sections/{academicSection}', [AcademicSectionController::class, 'show']);
    Route::get('/academic/sections/{academicSection}/students', [AcademicSectionController::class, 'students']);

    Route::get('/academic/enrollments', [StudentEnrollmentController::class, 'index']);
    Route::get('/academic/enrollments/history/{user}', [StudentEnrollmentController::class, 'history']);
});

// ---------- ADMIN ----------
Route::middleware(['auth:sanctum', 'role:admin,teacher,encoder'])->group(function () {
    Route::put('/academic/settings', [AcademicSettingsController::class, 'update']);

    Route::post('/academic/levels', [AcademicLevelController::class, 'store']);
    Route::put('/academic/levels/{academicLevel}', [AcademicLevelController::class, 'update']);
    Route::delete('/academic/levels/{academicLevel}', [AcademicLevelController::class, 'destroy']);

    Route::post('/academic/sections', [AcademicSectionController::class, 'store']);
    Route::put('/academic/sections/{academicSection}', [AcademicSectionController::class, 'update']);
    Route::delete('/academic/sections/{academicSection}', [AcademicSectionController::class, 'destroy']);

    Route::post('/academic/enrollments', [StudentEnrollmentController::class, 'store']);
    Route::post('/academic/enrollments/bulk', [StudentEnrollmentController::class, 'bulkEnroll']);
    Route::put('/academic/enrollments/{enrollment}/transfer', [StudentEnrollmentController::class, 'transfer']);
    Route::put('/academic/enrollments/{enrollment}/promote', [StudentEnrollmentController::class, 'promote']);
    Route::delete('/academic/enrollments/{enrollment}', [StudentEnrollmentController::class, 'destroy']);

    Route::post('/exams/{exam}/academic-assign', [AcademicExamAssignmentController::class, 'assign']);
});