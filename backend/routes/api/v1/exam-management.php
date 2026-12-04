<?php

use App\Http\Controllers\Api\V1\Admin\ExamImportExportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Exam Management Routes - V1
|--------------------------------------------------------------------------
*/

Route::prefix('admin/exams')->middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/export', [ExamImportExportController::class, 'export']);
    Route::post('/validate-json', [ExamImportExportController::class, 'validateNew']);
    Route::post('/preview-update', [ExamImportExportController::class, 'previewUpdate']);
    Route::post('/apply-update', [ExamImportExportController::class, 'applyUpdate']);
    Route::post('/create-new', [ExamImportExportController::class, 'createNew']);
    Route::post('/create-json', [ExamImportExportController::class, 'createNew']);
});
