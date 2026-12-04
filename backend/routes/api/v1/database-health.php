<?php

use App\Http\Controllers\Api\V1\Admin\DatabaseHealthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Database Health Routes - V1
|--------------------------------------------------------------------------
|
| These endpoints provide database diagnostic and health information.
| All routes are protected by 'auth:sanctum' and 'role:admin' middleware.
|
*/

Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin/database')->group(function () {

    // Index usage statistics from MySQL performance_schema
    Route::get('/index-usage', [DatabaseHealthController::class, 'indexUsage']);
});
