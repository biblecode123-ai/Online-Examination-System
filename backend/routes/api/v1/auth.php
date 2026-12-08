<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\GoogleAuthController;
use App\Http\Controllers\Api\V1\Auth\TelegramAuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Auth Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- PUBLIC AUTH ----------
Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:3,1');

Route::post('/register/promoter', [AuthController::class, 'registerPromoter'])
    ->middleware('throttle:3,1');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Staff portal sign-in (admin + teacher). The student endpoint above rejects
// privileged roles, so the teacher/admin UI calls this instead.
Route::post('/staff-login', [AuthController::class, 'staffLogin'])
    ->middleware('throttle:staff-login');

Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
    ->middleware('throttle:3,1');

Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:5,1');

// ---------- GOOGLE OAUTH ----------
Route::get('/auth/google', [GoogleAuthController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [GoogleAuthController::class, 'handleGoogleCallback']);
Route::post('/auth/google/mobile', [GoogleAuthController::class, 'handleGoogleMobile']);

// ---------- TELEGRAM LOGIN (v1 only; see AUTH_AUDIT.md F-9) ----------
Route::post('/auth/telegram', [TelegramAuthController::class, 'login'])
    ->middleware('throttle:5,1');

// Telegram-first registration: creates a student account from a verified
// widget payload when the identity has no Ofijan account yet.
Route::post('/auth/telegram/register', [TelegramAuthController::class, 'register'])
    ->middleware('throttle:5,1');

// ---------- EMAIL VERIFICATION ----------
// Signed (signature+expiry validated by middleware) and unauthenticated by
// design: the link arrives by email.
Route::get('/auth/email/verify/{userId}/{hash}', [EmailVerificationController::class, 'verify'])
    ->name('auth.email.verify')
    ->middleware('signed');

// ---------- PROTECTED AUTH ----------
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::get('/auth/me', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    // First-time password setup for social sign-ups (no current password known).
    Route::post('/set-password', [AuthController::class, 'setPassword'])
        ->middleware('throttle:5,1');
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);

    // Telegram account linking (identity binding for the signed-in user)
    Route::post('/auth/telegram/link', [TelegramAuthController::class, 'link'])
        ->middleware('throttle:5,1');
    Route::delete('/auth/telegram', [TelegramAuthController::class, 'unlink'])
        ->middleware('throttle:5,1');
    Route::get('/auth/telegram/status', [TelegramAuthController::class, 'status']);

    // Email verification resend (throttled per-user; see verification-resend limiter)
    Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:verification-resend');

    // Google Account Linking
    Route::get('/auth/google/link', [GoogleAuthController::class, 'linkGoogleAccount']);
    Route::get('/auth/google/link/callback', [GoogleAuthController::class, 'handleLinkCallback']);
    Route::post('/auth/google/unlink', [GoogleAuthController::class, 'unlinkGoogleAccount']);
    Route::post('/auth/google/check', [GoogleAuthController::class, 'checkGoogleLink']);
});
