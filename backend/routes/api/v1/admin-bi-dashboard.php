<?php

use App\Http\Controllers\Api\V1\Dashboard\AdminBiDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business Intelligence Dashboard Routes - V1
|--------------------------------------------------------------------------
|
| These endpoints provide comprehensive analytics for the admin BI dashboard.
| All routes are protected by 'auth:sanctum' and 'role:admin' middleware.
|
*/

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin/bi/dashboard')->group(function () {

    // ─── SECTION 1: SYSTEM OVERVIEW ───────────────────────────
    Route::get('/summary', [AdminBiDashboardController::class, 'summary']);

    // ─── SECTION 2: EXAM INTELLIGENCE ─────────────────────────
    Route::get('/top-exams', [AdminBiDashboardController::class, 'topExams']);
    Route::get('/top-categories', [AdminBiDashboardController::class, 'topCategories']);

    // ─── SECTION 3: STUDENT ANALYTICS ─────────────────────────
    Route::get('/top-departments', [AdminBiDashboardController::class, 'topDepartments']);
    Route::get('/users/distribution', [AdminBiDashboardController::class, 'userDistribution']);
    Route::get('/users/universities', [AdminBiDashboardController::class, 'universityStatistics']);
    Route::get('/users/directory', [AdminBiDashboardController::class, 'userDirectory']);
    Route::get('/users/growth', [AdminBiDashboardController::class, 'userGrowth']);

    // ─── SECTION 4: REVENUE INTELLIGENCE ──────────────────────
    Route::get('/revenue', [AdminBiDashboardController::class, 'revenue']);

    // ─── SECTION 5: MARKETING ANALYTICS ───────────────────────
    Route::get('/marketing', [AdminBiDashboardController::class, 'marketing']);
    Route::get('/marketing/student-list', [AdminBiDashboardController::class, 'marketingStudentList']);

    // ─── ALL METRICS (single call) ────────────────────────────

    // ─── SECTION 6: PARTICIPATION & PERFORMANCE (Phase 2) ─────
    Route::get('/exam-analytics', [AdminBiDashboardController::class, 'examAnalytics']);
    Route::get('/category-analytics', [AdminBiDashboardController::class, 'categoryAnalytics']);
    Route::get('/retakes', [AdminBiDashboardController::class, 'retakes']);
    Route::get('/mode-analytics', [AdminBiDashboardController::class, 'modeAnalytics']);
    Route::get('/department-analytics', [AdminBiDashboardController::class, 'departmentAnalytics']);
    Route::get('/all', [AdminBiDashboardController::class, 'allMetrics']);
});
