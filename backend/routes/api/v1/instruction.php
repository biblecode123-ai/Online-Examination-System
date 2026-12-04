<?php

use App\Http\Controllers\Api\V1\Exam\InstructionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Instruction Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::apiResource('instructions', InstructionController::class);
});
