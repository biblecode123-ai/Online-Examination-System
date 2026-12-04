<?php

use App\Http\Controllers\Api\V1\Exam\ExamCategoryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Exam Category Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/exam-categories', [ExamCategoryController::class, 'index']);
Route::get('/exam-categories/popular', [ExamCategoryController::class, 'getPopular']);
Route::get('/exam-categories/test', [ExamCategoryController::class, 'testEndpoint']);
Route::get('/exam-categories/statistics', [ExamCategoryController::class, 'getWithStatistics']);
Route::get('/exam-categories/distribution', [ExamCategoryController::class, 'getCategoryDistribution']);
Route::get('/exam-categories/{id}', [ExamCategoryController::class, 'show'])->middleware('exam.category.auth');
Route::get('/exam-categories/{id}/exams', [ExamCategoryController::class, 'getExams'])->middleware('exam.category.auth');
Route::get('/categories/current', [ExamCategoryController::class, 'current']);

// ---------- MULTI-ROLE CRUD ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::post('/exam-categories', [ExamCategoryController::class, 'store']);
    Route::put('/exam-categories/{id}', [ExamCategoryController::class, 'update']);
    Route::delete('/exam-categories/{id}', [ExamCategoryController::class, 'destroy']);
    Route::put('/exam-categories/{id}/activate', [ExamCategoryController::class, 'activate']);
    Route::put('/exam-categories/{id}/deactivate', [ExamCategoryController::class, 'deactivate']);

    Route::get('/content/exam-categories', [ExamCategoryController::class, 'index']);
});

// ---------- ALL AUTHENTICATED READ ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder,student,teacher'])->group(function () {
    Route::get('/exam-categories/search', [ExamCategoryController::class, 'search']);
    Route::get('/exam-categories/name/{name}', [ExamCategoryController::class, 'getByName']);
    Route::get('/exam-categories/topics-questions', [ExamCategoryController::class, 'getWithTopicsAndQuestions']);
    Route::get('/exam-categories/exams-questions', [ExamCategoryController::class, 'getWithExamsAndQuestions']);
    Route::get('/exam-categories/available-exams', [ExamCategoryController::class, 'getWithAvailableExams']);
    Route::get('/exam-categories/dashboard', [ExamCategoryController::class, 'getDashboardOverview']);
    Route::get('/exam-categories/{id}/statistics', [ExamCategoryController::class, 'getPerformanceStatistics']);
});
