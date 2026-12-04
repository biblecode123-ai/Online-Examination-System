<?php

use App\Http\Controllers\Api\V1\Dashboard\AdminController;
use App\Http\Controllers\Api\V1\Dashboard\AnalyticsController;
use App\Http\Controllers\Api\V1\Dashboard\AdminAnalyticsController;
use App\Http\Controllers\Api\V1\Dashboard\StudentEngagementController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Dashboard Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- ADMIN DASHBOARD ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/dashboard', [AdminController::class, 'dashboard']);
    Route::get('/admin/stats', [AdminController::class, 'getDashboardStats']);
    Route::get('/admin/detailed-analytics', [AdminController::class, 'getDetailedAnalytics']);
    Route::get('/admin/premium-users', [AdminController::class, 'getPremiumUsers']);

    // Admin User Management
    Route::get('/admin/users', [AdminController::class, 'getAllUsers']);
    Route::get('/admin/users/stats', [AdminController::class, 'userStatistics']);

    // Analytics
    Route::get('/admin/analytics/users', [AnalyticsController::class, 'getUserAnalytics']);
    Route::get('/admin/analytics/exams', [AnalyticsController::class, 'getExamAnalytics']);
    Route::get('/admin/analytics/topics', [AnalyticsController::class, 'getTopicAnalytics']);
    Route::get('/admin/analytics/questions', [AnalyticsController::class, 'getQuestionAnalytics']);
    Route::get('/admin/analytics/dashboard', [AnalyticsController::class, 'getDashboard']);
    Route::get('/admin/analytics/revenue', [AnalyticsController::class, 'getRevenueAnalytics']);

    // New Analytics
    Route::get('/admin/exam-categories/analytics', [AdminAnalyticsController::class, 'getCategoryAnalytics']);
    Route::get('/admin/exams/analytics', [AdminAnalyticsController::class, 'getExamAnalytics']);
    Route::get('/admin/dashboard/stats', [AdminAnalyticsController::class, 'getDashboardStats']);

    // Student Engagement & Activity Analytics (derived from domain records)
    Route::get('/admin/analytics/student-engagement/overview', [StudentEngagementController::class, 'overview']);
    Route::get('/admin/analytics/student-engagement/departments', [StudentEngagementController::class, 'departments']);
    Route::get('/admin/analytics/student-engagement/universities', [StudentEngagementController::class, 'universities']);
    Route::get('/admin/analytics/student-engagement/trend', [StudentEngagementController::class, 'trend']);
    Route::get('/admin/analytics/student-engagement/features', [StudentEngagementController::class, 'features']);
    Route::get('/admin/analytics/student-engagement/breakdown', [StudentEngagementController::class, 'breakdown']);

    // Reports
    Route::get('/reports/performance', [AdminController::class, 'getDashboardStats']);

    // Admin routes for exam preference management
    Route::get('/admin/exam-preferences', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'index']);
    Route::post('/admin/exam-preferences', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'store']);
    Route::get('/admin/exam-preferences/search', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'search']);
    Route::get('/admin/exam-preferences/statistics', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'getStatistics']);
    Route::get('/admin/exam-preferences/dashboard', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'getDashboardOverview']);
    Route::get('/admin/exam-preferences/difficulty/{difficulty}', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'getByDifficulty']);
    Route::get('/admin/exam-preferences/student/{studentId}', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'getStudentPreferences']);
    Route::get('/admin/exam-preferences/student/{studentId}/summary', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'getStudentSummary']);
    Route::get('/admin/exam-preferences/{id}', [\App\Http\Controllers\Api\V1\Student\StudentExamPreferenceController::class, 'show']);
});

// ---------- ENCODER DASHBOARD ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder'])->group(function () {
    Route::get('/encoder/dashboard', [\App\Http\Controllers\Api\V1\Common\UserController::class, 'encoderDashboard']);
});
