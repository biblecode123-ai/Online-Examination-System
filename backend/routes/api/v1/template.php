<?php

use App\Http\Controllers\Api\V1\Media\TemplateController;
use App\Http\Controllers\Api\V1\Media\TemplateCategoryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Template Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- TEMPLATE CATEGORIES (Public) ----------
Route::get('/template-categories', [TemplateCategoryController::class, 'index']);
Route::get('/template-categories/{id}', [TemplateCategoryController::class, 'show']);

// ---------- TEMPLATES (Public Read) ----------
Route::get('/templates', [TemplateController::class, 'index']);
Route::get('/templates/{id}', [TemplateController::class, 'show']);
Route::get('/templates/category/{categoryId}', [TemplateController::class, 'getByCategory']);

// ---------- TEMPLATE DOWNLOADS (Authenticated) ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/templates/{id}/download', [TemplateController::class, 'download']);
    Route::get('/templates/{id}/download-file', [TemplateController::class, 'downloadFile'])->name('templates.download.file');
    Route::get('/my-template-downloads', [TemplateController::class, 'getUserDownloads']);
});
