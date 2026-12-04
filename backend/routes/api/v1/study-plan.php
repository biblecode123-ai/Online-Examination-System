<?php

use App\Http\Controllers\Api\StudyPlanController;
use App\Http\Controllers\Api\StudyPlanAvailabilityController;
use App\Http\Controllers\Api\StudyPlanNotificationController;
use App\Http\Controllers\Api\StudyPlanTargetController;
use App\Http\Controllers\Api\StudyPlanTaskController;
use App\Http\Controllers\Api\DocumentPlanController;
use App\Http\Controllers\Api\StudyQuizController;
use App\Http\Controllers\Api\StudyAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Study Plan Routes - V1
|--------------------------------------------------------------------------
*/

// Public endpoints (no auth required)
// Platform-wide aggregates; harmless but no reason to serve to guests.
Route::get('study-plans/statistics', [StudyPlanController::class, 'statistics'])->middleware('auth:sanctum');
// NOTE: study-plans index requires auth — it lists students' personal study
// plans, and the controller only scopes by student_id when a user is present.
Route::get('study-plans', [StudyPlanController::class, 'index'])->middleware('auth:sanctum');

// Admin study plans endpoints (with auth)
Route::middleware(['auth:sanctum', 'roles:admin,encoder'])->group(function () {
    // Canonical routes
    Route::get('admin/study/plans', [StudyAdminController::class, 'plans']);
    Route::get('admin/study/plans/{id}', [StudyAdminController::class, 'planDetail']);
    Route::get('admin/study/tasks', [StudyAdminController::class, 'tasks']);
    Route::get('admin/study/tasks/{id}', [StudyAdminController::class, 'taskDetail']);
    Route::get('admin/study/sessions', [StudyAdminController::class, 'sessions']);
    Route::get('admin/study/quizzes', [StudyAdminController::class, 'quizzes']);
    Route::get('admin/study/quizzes/{id}', [StudyAdminController::class, 'quizDetail']);
    Route::get('admin/study/progress', [StudyAdminController::class, 'progress']);
    Route::get('admin/study/at-risk', [StudyAdminController::class, 'atRiskStudents']);
    Route::get('admin/study/analytics', [StudyAdminController::class, 'analytics']);

    // Hyphenated aliases — the CMS calls /admin/study-plans (and friends);
    // without these the proxy returned HTML 404 -> 502.
    Route::get('admin/study-plans', [StudyAdminController::class, 'plans']);
    Route::get('admin/study-plans/{id}', [StudyAdminController::class, 'planDetail']);
    Route::get('admin/study-tasks', [StudyAdminController::class, 'tasks']);
    Route::get('admin/study-tasks/{id}', [StudyAdminController::class, 'taskDetail']);
    Route::get('admin/study-sessions', [StudyAdminController::class, 'sessions']);
    Route::get('admin/study-quizzes', [StudyAdminController::class, 'quizzes']);
    Route::get('admin/study-quizzes/{id}', [StudyAdminController::class, 'quizDetail']);
    Route::get('admin/study-progress', [StudyAdminController::class, 'progress']);
    Route::get('admin/study-at-risk', [StudyAdminController::class, 'atRiskStudents']);
    Route::get('admin/study-analytics', [StudyAdminController::class, 'analytics']);

    Route::get('admin/study/notifications', [StudyAdminController::class, 'notifications']);
    Route::get('admin/study/students/{id}/insights', [StudyAdminController::class, 'studentInsights']);
    Route::get('admin/study/blueprint-readiness', [StudyAdminController::class, 'getBlueprintReadiness']);
    Route::get('admin/study-notifications', [StudyAdminController::class, 'notifications']);
    Route::get('admin/study-students/{id}/insights', [StudyAdminController::class, 'studentInsights']);
    Route::get('admin/study-blueprint-readiness', [StudyAdminController::class, 'getBlueprintReadiness']);

    // Study time by department (CMS Study tab)
    Route::get('admin/study/study-time', [StudyAdminController::class, 'studyTimeByDepartment']);
});

Route::middleware('auth:sanctum')->group(function () {
    // Study Plans — literal routes must come BEFORE the resource route
    // to prevent 'dashboard', 'statistics' etc. from matching {studyPlan}.
    Route::get('study-plans/dashboard', [StudyPlanController::class, 'dashboard']);

    // Student plans alias (for frontend routing)
    Route::get('student-plans', [StudyPlanController::class, 'index']);

    Route::get('study-plans/{id}/progress', [StudyPlanController::class, 'progress']);

    Route::apiResource('study-plans', StudyPlanController::class);
    Route::post('study-plans/{studyPlan}/pause', [StudyPlanController::class, 'pause']);
    Route::post('study-plans/{studyPlan}/resume', [StudyPlanController::class, 'resume']);

    // Study Plan Targets
    Route::get('study-plans/{study_plan}/targets', [StudyPlanTargetController::class, 'index']);
    Route::post('study-plans/{study_plan}/targets', [StudyPlanTargetController::class, 'store']);
    Route::delete('study-plan-targets/{id}', [StudyPlanTargetController::class, 'destroy']);

    // Study Plan Availability
    Route::get('study-plans/{study_plan}/availabilities', [StudyPlanAvailabilityController::class, 'index']);
    Route::post('study-plans/{study_plan}/availabilities', [StudyPlanAvailabilityController::class, 'store']);
    Route::put('study-plans/{study_plan}/availabilities/{id}', [StudyPlanAvailabilityController::class, 'update']);
    Route::delete('study-plans/{study_plan}/availabilities/{id}', [StudyPlanAvailabilityController::class, 'destroy']);

    // Study Plan Tasks
    Route::get('study-plans/{study_plan}/tasks', [StudyPlanController::class, 'tasks']);
    Route::post('study-plans/{study_plan}/generate-tasks', [StudyPlanController::class, 'regenerateTasks']);
    Route::get('study-plan-tasks/{id}', [StudyPlanTaskController::class, 'show']);
    Route::post('study-plan-tasks/{id}/complete', [StudyPlanTaskController::class, 'markComplete']);
    Route::post('study-plan-tasks/{id}/skip', [StudyPlanTaskController::class, 'markSkip']);
    Route::get('study-plan-tasks/{id}/materials', [StudyPlanTaskController::class, 'materials']);

    // Study Plan Notifications
    Route::get('study-plan-notifications', [StudyPlanNotificationController::class, 'index']);
    Route::post('study-plan-notifications/{id}/read', [StudyPlanNotificationController::class, 'markRead']);

    // Study Plan Quiz
    Route::post('study-plan-tasks/{id}/generate-quiz', [StudyQuizController::class, 'generateQuiz']);

    // Document-based Study Plan
    Route::post('study-plans/from-document/{materialId}', [DocumentPlanController::class, 'generate']);
});
