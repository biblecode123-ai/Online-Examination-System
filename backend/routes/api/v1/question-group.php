<?php

use App\Http\Controllers\Api\V1\Question\QuestionGroupController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Question Group Routes - V1
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::apiResource('question-groups', QuestionGroupController::class);

    // Custom routes for question association and reordering
    Route::post('question-groups/{questionGroup}/questions', [QuestionGroupController::class, 'addQuestions']);
    Route::delete('question-groups/{questionGroup}/questions/{question}', [QuestionGroupController::class, 'removeQuestion']);
    Route::put('question-groups/{questionGroup}/questions/reorder', [QuestionGroupController::class, 'reorderQuestions']);
    Route::post('question-groups/reorder', [QuestionGroupController::class, 'reorder']);
});
