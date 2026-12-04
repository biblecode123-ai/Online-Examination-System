<?php

use App\Http\Controllers\Api\V1\Settings\SettingsController;
use App\Http\Controllers\Api\V1\Admin\ShortNoteProtectionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Settings Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {

    Route::get('/admin/short-note-protection/settings', [ShortNoteProtectionController::class, 'settings']);
    Route::put('/admin/short-note-protection/settings', [ShortNoteProtectionController::class, 'updateSettings']);
    Route::get('/admin/short-note-protection/events', [ShortNoteProtectionController::class, 'events']);
    Route::get('/admin/short-note-protection/students', [ShortNoteProtectionController::class, 'students']);

    Route::get('/admin/settings', [SettingsController::class, 'getSettings']);
    Route::put('/admin/settings', [SettingsController::class, 'updateSettings']);
});
