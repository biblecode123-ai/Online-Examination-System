<?php

use App\Http\Controllers\Api\V1\Admin\ResultsExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/results/export', [ResultsExportController::class, 'export']);
});

Route::middleware(['auth:sanctum', 'roles:admin,teacher'])->group(function () {
    Route::get('/teacher/real-exams/{exam}/results/export', [ResultsExportController::class, 'export']);
});
