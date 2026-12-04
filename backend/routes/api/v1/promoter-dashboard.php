<?php

use App\Http\Controllers\Api\V1\Promoter\PromoterDashboardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Promoter Dashboard Routes - V1
|--------------------------------------------------------------------------
|
| These endpoints provide the promoter-facing dashboard data.
| All routes are protected by 'auth:sanctum' middleware.
| Data is always scoped to the authenticated promoter only.
|
*/

Route::middleware('auth:sanctum')->prefix('promoter/dashboard')->group(function () {

    // ─── SECTION 1: OVERVIEW ────────────────────────────
    Route::get('/summary', [PromoterDashboardController::class, 'summary']);

    // ─── SECTION 2: REFERRAL ANALYTICS ──────────────────
    Route::get('/referrals', [PromoterDashboardController::class, 'referralAnalytics']);

    // ─── SECTION 3: USERS ───────────────────────────────
    Route::get('/users', [PromoterDashboardController::class, 'userList']);

    // ─── SECTION 4: REVENUE ─────────────────────────────
    Route::get('/revenue', [PromoterDashboardController::class, 'revenue']);

    // ─── SECTION 5: COMMISSIONS ─────────────────────────
    Route::get('/commissions', [PromoterDashboardController::class, 'commissionHistory']);

    // ─── SECTION 6: MARKETING PERFORMANCE ───────────────
    Route::get('/performance', [PromoterDashboardController::class, 'performance']);

    // ─── ALL METRICS (single call for homepage) ─────────
    Route::get('/all', [PromoterDashboardController::class, 'allMetrics']);
});
