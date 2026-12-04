<?php

use App\Http\Controllers\Api\V1\Media\StudyMaterialController;
use App\Http\Controllers\Api\V1\Media\StudentShortNoteController;
use App\Http\Controllers\Api\V1\Media\TemplateController;
use App\Http\Controllers\Api\V1\Media\TemplateCategoryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Media Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- STUDY MATERIALS (Public Read) ----------
Route::get('/study-materials', [StudyMaterialController::class, 'index']);
Route::get('/study-materials/{studyMaterial}', [StudyMaterialController::class, 'show']);

// ---------- STUDY MATERIALS (Auth Write) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/study-materials/{studyMaterial}/download', [StudyMaterialController::class, 'download']);
});

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::post('/study-materials', [StudyMaterialController::class, 'store']);
    Route::put('/study-materials/{studyMaterial}', [StudyMaterialController::class, 'update']);
    Route::delete('/study-materials/{studyMaterial}', [StudyMaterialController::class, 'destroy']);
});

// ---------- PROTECTED SHORT NOTES (Student Viewer) ----------
// Lean list for discovery — no note content, ever.
Route::get('/short-notes', [StudentShortNoteController::class, 'index']);

// Protected detail: auth + entitlement + department ownership + per-user rate
// limit + access logging. Content is only ever delivered through this
// authorized endpoint.
Route::middleware(['auth:sanctum', 'throttle:short-notes', 'department'])->group(function () {
    Route::get('/short-notes/{id}', [StudentShortNoteController::class, 'show']);
    Route::get('/short-notes/{id}/stream', [StudentShortNoteController::class, 'stream']);
    Route::get('/short-notes/{id}/related-questions', [StudentShortNoteController::class, 'relatedQuestions']);
});

Route::middleware(['auth:sanctum', 'throttle:short-notes'])
    ->post('/short-notes/{id}/protection-events', [StudentShortNoteController::class, 'reportProtectionEvents']);

Route::middleware(['auth:sanctum', 'throttle:short-notes'])
    ->post('/short-notes/{id}/reauthorize', [StudentShortNoteController::class, 'reauthorize']);

// ---------- TEMPLATES (Public Read) ----------
Route::get('/template-categories', [TemplateCategoryController::class, 'index']);
Route::get('/template-categories/{id}', [TemplateCategoryController::class, 'show']);
Route::get('/templates', [TemplateController::class, 'index']);
Route::get('/templates/{id}', [TemplateController::class, 'show']);
Route::get('/templates/category/{categoryId}', [TemplateController::class, 'getByCategory']);

// ---------- TEMPLATES (Auth Download) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/templates/{id}/download', [TemplateController::class, 'download']);
    Route::get('/templates/{id}/download-file', [TemplateController::class, 'downloadFile'])->name('templates.download.file');
    Route::get('/my-template-downloads', [TemplateController::class, 'getUserDownloads']);
});
