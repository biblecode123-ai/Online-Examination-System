<?php

use App\Http\Controllers\Api\V1\Affiliate\AdminAffiliateController;
use App\Http\Controllers\Api\V1\Affiliate\PromoterAffiliateController;
use App\Http\Controllers\Api\V1\Affiliate\PromoterRegistrationController;
use App\Http\Controllers\Api\V1\Affiliate\TrackingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Affiliate Marketing Routes - V1
|--------------------------------------------------------------------------
|
| Module: Affiliate Marketing & Referral System
| Prefix: /api/v1
|
| Organized by access level:
| 1. PUBLIC - Click tracking (no auth)
| 2. AUTHENTICATED - Any logged-in user (profile, application)
| 3. PROMOTER - Promoter's own dashboard/links/wallet
| 4. ADMIN - Full management
|
*/

// ==============================================================
// 1. PUBLIC ROUTES
// ==============================================================

// Click tracking (no auth required - accessed via referral links)
Route::post('/affiliate/track-click', [TrackingController::class, 'trackClick'])->middleware('throttle:60,1');
Route::get('/affiliate/track-click', [TrackingController::class, 'trackClick'])->middleware('throttle:60,1');

// ==============================================================
// 2. AUTHENTICATED USER ROUTES
// ==============================================================

Route::middleware('auth:sanctum')->group(function () {

    // Promoter Application / Registration
    Route::post('/affiliate/apply', [PromoterRegistrationController::class, 'apply'])->middleware('throttle:5,1');
    Route::get('/affiliate/application-status', [PromoterRegistrationController::class, 'applicationStatus']);
    Route::post('/affiliate/withdraw-application', [PromoterRegistrationController::class, 'withdrawApplication']);

    // Promoter Dashboard & Profile
    Route::get('/affiliate/dashboard', [PromoterAffiliateController::class, 'dashboard']);
    Route::get('/affiliate/profile', [PromoterAffiliateController::class, 'profile']);
    Route::put('/affiliate/profile', [PromoterAffiliateController::class, 'updateProfile']);

    // Referral Links
    Route::get('/affiliate/links', [PromoterAffiliateController::class, 'referralLinks']);
    Route::post('/affiliate/links', [PromoterAffiliateController::class, 'storeReferralLink']);

    // Commissions
    Route::get('/affiliate/commissions', [PromoterAffiliateController::class, 'commissions']);
    Route::get('/affiliate/commissions/summary', [PromoterAffiliateController::class, 'commissionSummary']);

    // Wallet
    Route::get('/affiliate/wallet', [PromoterAffiliateController::class, 'wallet']);

    // Withdrawals
    Route::get('/affiliate/withdrawals', [PromoterAffiliateController::class, 'withdrawals']);
    Route::post('/affiliate/withdrawals', [PromoterAffiliateController::class, 'requestWithdrawal']);

    // Referrals
    Route::get('/affiliate/referrals', [PromoterAffiliateController::class, 'myReferrals']);
});

// ==============================================================
// 3. BACKWARD COMPATIBILITY: /promoter PREFIX (old route pattern)
// ==============================================================

Route::middleware('auth:sanctum')->prefix('promoter')->group(function () {
    // Promoter Registration (backward compatibility)
    Route::post('/affiliate/apply', [PromoterRegistrationController::class, 'apply']);
    Route::get('/affiliate/application-status', [PromoterRegistrationController::class, 'applicationStatus']);
    Route::post('/affiliate/withdraw-application', [PromoterRegistrationController::class, 'withdrawApplication']);

    // Profile & Dashboard
    Route::get('/affiliate/dashboard', [PromoterAffiliateController::class, 'dashboard']);
    Route::get('/affiliate/profile', [PromoterAffiliateController::class, 'profile']);
    Route::put('/affiliate/profile', [PromoterAffiliateController::class, 'updateProfile']);

    // Referral Links
    Route::get('/affiliate/links', [PromoterAffiliateController::class, 'referralLinks']);
    Route::post('/affiliate/links', [PromoterAffiliateController::class, 'storeReferralLink']);

    // Commissions
    Route::get('/affiliate/commissions', [PromoterAffiliateController::class, 'commissions']);
    Route::get('/affiliate/commissions/summary', [PromoterAffiliateController::class, 'commissionSummary']);

    // Wallet
    Route::get('/affiliate/wallet', [PromoterAffiliateController::class, 'wallet']);

    // Withdrawals
    Route::get('/affiliate/withdrawals', [PromoterAffiliateController::class, 'withdrawals']);
    Route::post('/affiliate/withdrawals', [PromoterAffiliateController::class, 'requestWithdrawal']);

    // Referrals
    Route::get('/affiliate/referrals', [PromoterAffiliateController::class, 'myReferrals']);
});

// ==============================================================
// 4. ADMIN ROUTES
// ==============================================================

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    // Dashboard & Analytics
    Route::get('/affiliate/analytics', [AdminAffiliateController::class, 'analytics']);

    // Promoters
    Route::get('/affiliate/promoters', [AdminAffiliateController::class, 'promoters']);
    Route::post('/affiliate/promoters', [AdminAffiliateController::class, 'storePromoter']);
    Route::get('/affiliate/promoters/{id}', [AdminAffiliateController::class, 'showPromoter']);
    Route::put('/affiliate/promoters/{id}', [AdminAffiliateController::class, 'updatePromoter']);

    // Promoter Application Workflow
    Route::post('/affiliate/promoters/{id}/approve-application', [AdminAffiliateController::class, 'approvePromoterApplication']);
    Route::post('/affiliate/promoters/{id}/reject-application', [AdminAffiliateController::class, 'rejectPromoterApplication']);

    // Promoter Status Management
    Route::post('/affiliate/promoters/{id}/activate', [AdminAffiliateController::class, 'activatePromoter']);
    Route::post('/affiliate/promoters/{id}/suspend', [AdminAffiliateController::class, 'suspendPromoter']);
    Route::delete('/affiliate/promoters/{id}', [AdminAffiliateController::class, 'deletePromoter']);
    Route::post('/affiliate/promoters/{id}/restore', [AdminAffiliateController::class, 'restorePromoter']);

    // Convert existing user to promoter
    Route::post('/promoters/convert', [AdminAffiliateController::class, 'convertPromoter']);

    // Promoter Reports
    Route::get('/affiliate/promoters/{id}/report', [AdminAffiliateController::class, 'promoterReport']);

    // Referral Links
    Route::get('/affiliate/links', [AdminAffiliateController::class, 'referralLinks']);

    // Attributions
    Route::get('/affiliate/attributions', [AdminAffiliateController::class, 'attributions']);

    // Commissions
    Route::get('/affiliate/commissions', [AdminAffiliateController::class, 'commissions']);
    Route::post('/affiliate/commissions/{id}/approve', [AdminAffiliateController::class, 'approveCommission']);
    Route::post('/affiliate/commissions/{id}/reject', [AdminAffiliateController::class, 'rejectCommission']);
    Route::post('/affiliate/commissions/{id}/mark-paid', [AdminAffiliateController::class, 'markCommissionPaid']);
    Route::post('/affiliate/commissions/bonus', [AdminAffiliateController::class, 'createBonusCommission']);

    // Withdrawals
    Route::get('/affiliate/withdrawals', [AdminAffiliateController::class, 'withdrawals']);
    Route::post('/affiliate/withdrawals/{id}/approve', [AdminAffiliateController::class, 'approveWithdrawal']);
    Route::post('/affiliate/withdrawals/{id}/reject', [AdminAffiliateController::class, 'rejectWithdrawal']);
    Route::post('/affiliate/withdrawals/{id}/mark-paid', [AdminAffiliateController::class, 'markWithdrawalPaid']);

    // Fraud Logs
    Route::get('/affiliate/fraud-logs', [AdminAffiliateController::class, 'fraudLogs']);
    Route::post('/affiliate/fraud-logs/{id}/resolve', [AdminAffiliateController::class, 'resolveFraudLog']);

    // Settings
    Route::get('/affiliate/settings', [AdminAffiliateController::class, 'settings']);
    Route::put('/affiliate/settings/{key}', [AdminAffiliateController::class, 'updateSetting']);
});
