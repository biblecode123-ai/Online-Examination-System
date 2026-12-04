<?php

use App\Http\Controllers\Api\V1\Practice\PracticeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Practice Routes - V1 (mobile topic practice)
|--------------------------------------------------------------------------
|
| Blueprint course areas map to a Course. These endpoints assemble a
| reusable per-course practice exam from the course's approved MCQs and
| run it through the standard exam-attempt pipeline (submission and
| scoring reuse POST /exams/public/attempt/{id}/submit).
|
*/

Route::get('/practice/courses/counts', [PracticeController::class, 'courseCounts']);

Route::post('/practice/course/{courseId}/start', [PracticeController::class, 'start'])
    ->middleware('throttle:exam-content');
