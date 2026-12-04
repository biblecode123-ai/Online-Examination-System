<?php

use App\Http\Controllers\Api\V1\ReferralController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Referral System Routes - V1
|--------------------------------------------------------------------------
|
| Module: Referral System, Points Ledger, Premium Control
| Prefix: /api/v1
|
| All routes are admin-only since these are management endpoints
| for the admin referrals dashboard.
|
*/

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('referrals')->group(function () {
    // Overview dashboard
    Route::get('overview', [ReferralController::class, 'overview']);

    // Leaderboard
    Route::get('leaderboard', [ReferralController::class, 'leaderboard']);

    // Points transaction ledger
    Route::get('ledger', [ReferralController::class, 'ledger']);

    // Point system settings
    Route::get('settings', [ReferralController::class, 'getSettings']);
    Route::put('settings', [ReferralController::class, 'updateSettings']);

    // Premium users managed via referrals
    Route::get('premium', [ReferralController::class, 'premiumUsers']);
    Route::get('premium/audit', [ReferralController::class, 'premiumAudit']);
});
