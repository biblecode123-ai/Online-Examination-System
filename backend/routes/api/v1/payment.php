<?php

use App\Http\Controllers\Api\V1\Payment\PaymentController;
use App\Http\Controllers\Api\V1\Payment\PaymentAccountController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Payment Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC ----------
Route::get('/payment-accounts', [PaymentAccountController::class, 'index']);
Route::get('/payment-accounts/{id}', [PaymentAccountController::class, 'show']);

// ---------- PAYMENT INSTRUCTIONS (Public: plan + accounts for Phase 2) ----------
Route::get('/plans/{planId}/payment-instructions', [PaymentController::class, 'getPaymentInstructions']);

// ---------- USER PAYMENT ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/payments/initiate', [PaymentController::class, 'initiate']);
    Route::post('/payments/submit-proof', [PaymentController::class, 'submitPaymentProof']);
    Route::post('/payments/{id}/re-upload', [PaymentController::class, 'reUploadReceipt']);
    Route::get('/payments/my', [PaymentController::class, 'myPayments']);
    Route::get('/payments/my-pending', [PaymentController::class, 'myPendingPayment']);
});

// ---------- ADMIN PAYMENT ----------
Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::get('/admin/payments', [PaymentController::class, 'index']);
    Route::get('/admin/payments/pending', [PaymentController::class, 'pending']);
    Route::get('/admin/payments/{id}/details', [PaymentController::class, 'details']);
    Route::get('/admin/payments/{id}/audit-log', [PaymentController::class, 'auditLog']);
    Route::post('/admin/payments/{id}/approve', [PaymentController::class, 'approve']);
    Route::post('/admin/payments/{id}/reject', [PaymentController::class, 'reject']);
    Route::post('/admin/payments/{id}/request-re-upload', [PaymentController::class, 'requestReUpload']);
    Route::get('/admin/reports', [PaymentController::class, 'reports']);

    // Telegram summaries (for cron jobs)
    Route::get('/admin/payments/telegram-summary', [PaymentController::class, 'telegramSummary']);
    Route::get('/admin/payments/telegram-weekly', [PaymentController::class, 'weeklySummary']);
    Route::get('/admin/payments/telegram-monthly', [PaymentController::class, 'monthlySummary']);

    // Payment Accounts
    Route::get('/admin/payment-accounts', [PaymentAccountController::class, 'adminIndex']);
    Route::post('/admin/payment-accounts', [PaymentAccountController::class, 'store']);
    Route::put('/admin/payment-accounts/{id}', [PaymentAccountController::class, 'update']);
    Route::delete('/admin/payment-accounts/{id}', [PaymentAccountController::class, 'destroy']);
});
