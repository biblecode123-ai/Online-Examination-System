<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Curriculum\BlueprintController;

Route::group(['prefix' => 'blueprints'], function () {
        Route::get('/departments', [BlueprintController::class, 'departmentsWithBlueprints']);
        Route::get('/department/{departmentId}', [BlueprintController::class, 'index']);
        Route::get('/tree/{departmentId}', [BlueprintController::class, 'tree']);
        Route::get('/{id}', [BlueprintController::class, 'show']);
        Route::get('/{id}/coverage', [BlueprintController::class, 'coverage']);
        Route::get('/{id}/validate', [BlueprintController::class, 'validationReport']);
});

Route::middleware(['auth:sanctum', 'role:admin'])->group(function () {
    Route::prefix('blueprints')->group(function () {
        Route::post('/', [BlueprintController::class, 'store']);
        Route::put('/{id}', [BlueprintController::class, 'update']);
        Route::delete('/{id}', [BlueprintController::class, 'destroy']);

        Route::post('/themes', [BlueprintController::class, 'storeTheme']);
        Route::put('/themes/{id}', [BlueprintController::class, 'updateTheme']);
        Route::delete('/themes/{id}', [BlueprintController::class, 'destroyTheme']);

        Route::post('/courses', [BlueprintController::class, 'storeCourse']);
        Route::put('/courses/{id}', [BlueprintController::class, 'updateCourse']);
        Route::delete('/courses/{id}', [BlueprintController::class, 'destroyCourse']);

        Route::put('/courses/{blueprintCourseId}/item-distribution', [BlueprintController::class, 'upsertItemDistribution']);

        Route::post('/outcomes', [BlueprintController::class, 'storeOutcome']);
        Route::put('/outcomes/{id}', [BlueprintController::class, 'updateOutcome']);
        Route::delete('/outcomes/{id}', [BlueprintController::class, 'destroyOutcome']);

        // Areas (course references) + competencies (chapter/topic/subtopic
        // references) — the structure the CMS builder and student tree use.
        Route::post('/areas', [BlueprintController::class, 'storeArea']);
        Route::put('/areas/{id}', [BlueprintController::class, 'updateArea']);
        Route::delete('/areas/{id}', [BlueprintController::class, 'destroyArea']);

        Route::post('/competencies', [BlueprintController::class, 'storeCompetency']);
        Route::put('/competencies/{id}', [BlueprintController::class, 'updateCompetency']);
        Route::delete('/competencies/{id}', [BlueprintController::class, 'destroyCompetency']);
    });
});
