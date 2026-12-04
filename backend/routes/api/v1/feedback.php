<?php

use App\Http\Controllers\Api\V1\FeedbackController;
use Illuminate\Support\Facades\Route;

// ─── PUBLIC FEEDBACK ROUTES ─────────────────────────────

// POST — submit feedback (requires auth)
Route::middleware(['auth:sanctum'])->group(function () {
    Route::post('/feedback', [FeedbackController::class, 'store']);
});

// GET — list published testimonials (public)
Route::get('/feedback', [FeedbackController::class, 'index']);
Route::get('/feedbacks', [FeedbackController::class, 'index']);
Route::get('/feedbacks/all', [FeedbackController::class, 'all']);

// ─── ADMIN FEEDBACK ROUTES ──────────────────────────────

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/feedback', [FeedbackController::class, 'all']);
    Route::get('/feedbacks', [FeedbackController::class, 'all']);
    Route::get('/feedbacks/pending', [FeedbackController::class, 'pending']);
    Route::get('/feedbacks/{id}', [FeedbackController::class, 'show']);
    Route::put('/feedbacks/{id}', [FeedbackController::class, 'update']);
    Route::post('/feedbacks/{id}/approve', [FeedbackController::class, 'approve']);
    Route::get('/feedback/statistics', [FeedbackController::class, 'statistics']);
});
