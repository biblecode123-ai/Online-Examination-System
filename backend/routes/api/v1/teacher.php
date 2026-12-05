<?php

use App\Http\Controllers\Api\V1\Teacher\TeacherDocxImportController;
use App\Http\Controllers\Api\V1\Teacher\TeacherRealExamController;
use App\Http\Controllers\Api\V1\Teacher\TeacherStudentImportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Teacher-Controlled Real Examination System
|--------------------------------------------------------------------------
| Authorization is enforced in the BACKEND: `roles:admin,teacher` keeps
| students out entirely (the legacy /teacher/* group previously allowed
| the student role), and every exam endpoint is scoped to the acting
| teacher's own exams inside the controllers.
*/

Route::prefix('teacher')->middleware(['auth:sanctum', 'roles:admin,teacher'])->group(function () {
    // Real Exam lifecycle workflow
    Route::get('/real-exams', [TeacherRealExamController::class, 'index']);
    Route::post('/real-exams', [TeacherRealExamController::class, 'store']);
    Route::get('/real-exams/{id}', [TeacherRealExamController::class, 'show']);
    Route::patch('/real-exams/{id}', [TeacherRealExamController::class, 'update']);

    Route::post('/real-exams/{id}/ready', [TeacherRealExamController::class, 'setReady']);
    Route::post('/real-exams/{id}/start', [TeacherRealExamController::class, 'start']);
    Route::post('/real-exams/{id}/complete', [TeacherRealExamController::class, 'complete']);
    Route::post('/real-exams/{id}/revert-to-draft', [TeacherRealExamController::class, 'revertToDraft']);

    // Access password (hashed; never readable through any API)
    Route::post('/real-exams/{id}/password', [TeacherRealExamController::class, 'setPassword']);

    // Attempt monitoring
    Route::get('/real-exams/{id}/attempts', [TeacherRealExamController::class, 'attempts']);

    // Exam structure: general instructions, parts/sections, shared material
    // and the question associations. Scoped to the teacher's own exams.
    Route::get('/exams/{examId}/structure', [\App\Http\Controllers\Api\V1\Exam\ExamSectionController::class, 'structure']);
    Route::put('/exams/{examId}/structure', [\App\Http\Controllers\Api\V1\Exam\ExamSectionController::class, 'saveStructure']);
    Route::post('/exams/{examId}/sections/media', [\App\Http\Controllers\Api\V1\Exam\ExamSectionController::class, 'uploadMedia']);

    // Assignment (locked once started)
    Route::get('/real-exams/{id}/students', [TeacherRealExamController::class, 'assignedStudents']);
    Route::post('/real-exams/{id}/students', [TeacherRealExamController::class, 'assignStudents']);
    Route::delete('/real-exams/{id}/students/{studentId}', [TeacherRealExamController::class, 'unassignStudent']);

    // Word (.docx) question import — upload, review drafts, then import.
    Route::get('/docx-imports/template', [TeacherDocxImportController::class, 'template']);
    Route::post('/real-exams/{exam}/docx-imports', [TeacherDocxImportController::class, 'store'])
        ->whereNumber('exam');
    Route::get('/real-exams/{exam}/docx-imports', [TeacherDocxImportController::class, 'index'])
        ->whereNumber('exam');
    Route::get('/docx-imports/{import}', [TeacherDocxImportController::class, 'show'])
        ->whereNumber('import');
    Route::post('/docx-imports/{import}/extract', [TeacherDocxImportController::class, 'extract'])
        ->whereNumber('import');
    Route::patch('/docx-imports/{import}/questions/{draft}', [TeacherDocxImportController::class, 'updateDraft'])
        ->whereNumber('import')->whereNumber('draft');
    Route::post('/docx-imports/{import}/questions/{draft}/skip', [TeacherDocxImportController::class, 'skip'])
        ->whereNumber('import')->whereNumber('draft');
    Route::post('/docx-imports/{import}/questions/{draft}/restore', [TeacherDocxImportController::class, 'restore'])
        ->whereNumber('import')->whereNumber('draft');
    Route::post('/docx-imports/{import}/import', [TeacherDocxImportController::class, 'run'])
        ->whereNumber('import');
    Route::delete('/docx-imports/{import}', [TeacherDocxImportController::class, 'destroy'])
        ->whereNumber('import');

    // Bulk student registration (Excel/CSV)
    Route::get('/students/import-template', [TeacherStudentImportController::class, 'template']);
    Route::post('/students/import/preview', [TeacherStudentImportController::class, 'preview'])
        ->middleware('throttle:20,1');
    Route::post('/students/import/confirm', [TeacherStudentImportController::class, 'confirm'])
        ->middleware('throttle:10,1');
    Route::get('/students/import/report/{token}', [TeacherStudentImportController::class, 'report']);
});
