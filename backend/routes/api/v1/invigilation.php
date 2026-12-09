<?php

use App\Http\Controllers\Api\V1\Admin\AdminInvigilationController;
use App\Http\Controllers\Api\V1\Invigilator\InvigilatorController;
use App\Http\Controllers\Api\V1\Teacher\TeacherInvigilationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API V1 — Invigilator Management and Examination Supervision
|--------------------------------------------------------------------------
| The acting user must be a teacher or administrator. Every endpoint then
| re-checks exam ownership, assignment and report ownership on the server.
| Invigilators never receive grading or result permissions here.
*/

Route::prefix('invigilation')
    ->middleware(['auth:sanctum', 'roles:admin,teacher'])
    ->group(function () {
        /* ── Invigilator workspace ─────────────────────────────── */
        Route::get('/summary', [InvigilatorController::class, 'summary']);
        Route::get('/examinations', [InvigilatorController::class, 'examinations']);
        Route::get('/examinations/{examId}', [InvigilatorController::class, 'show'])->whereNumber('examId');

        Route::post('/assignments/{assignmentId}/accept', [InvigilatorController::class, 'accept'])
            ->whereNumber('assignmentId')
            ->middleware('throttle:30,1');
        Route::post('/assignments/{assignmentId}/decline', [InvigilatorController::class, 'decline'])
            ->whereNumber('assignmentId')
            ->middleware('throttle:30,1');

        Route::get('/examinations/{examId}/attendance', [InvigilatorController::class, 'attendance'])->whereNumber('examId');
        Route::post('/examinations/{examId}/attendance', [InvigilatorController::class, 'saveAttendance'])
            ->whereNumber('examId')
            ->middleware('throttle:60,1');
        Route::put('/attendance/{attendanceId}', [InvigilatorController::class, 'updateAttendance'])
            ->whereNumber('attendanceId')
            ->middleware('throttle:60,1');
        Route::get('/examinations/{examId}/attendance/export', [InvigilatorController::class, 'exportAttendance'])->whereNumber('examId');

        Route::post('/examinations/{examId}/incidents', [InvigilatorController::class, 'storeIncident'])
            ->whereNumber('examId')
            ->middleware('throttle:20,1');
        Route::get('/incidents', [InvigilatorController::class, 'myIncidents']);
        Route::get('/incidents/{incidentId}', [InvigilatorController::class, 'incident'])->whereNumber('incidentId');
        Route::get('/evidence/{evidenceId}', [InvigilatorController::class, 'evidence'])->whereNumber('evidenceId');

        Route::get('/examinations/{examId}/report', [InvigilatorController::class, 'reportForm'])->whereNumber('examId');
        Route::post('/examinations/{examId}/report', [InvigilatorController::class, 'submitReport'])
            ->whereNumber('examId')
            ->middleware('throttle:10,1');
        Route::get('/reports', [InvigilatorController::class, 'myReports']);

        /* ── Examination creator ───────────────────────────────── */
        Route::get('/teaching/exams', [TeacherInvigilationController::class, 'exams']);
        Route::get('/teaching/teachers', [TeacherInvigilationController::class, 'teachers']);
        Route::get('/teaching/exams/{examId}/invigilators', [TeacherInvigilationController::class, 'assignments'])->whereNumber('examId');
        Route::post('/teaching/exams/{examId}/invigilators', [TeacherInvigilationController::class, 'assign'])
            ->whereNumber('examId')
            ->middleware('throttle:30,1');
        Route::put('/teaching/exams/{examId}/invigilators/{teacherId}', [TeacherInvigilationController::class, 'updateAssignment'])
            ->whereNumber('examId')->whereNumber('teacherId');
        Route::delete('/teaching/exams/{examId}/invigilators/{teacherId}', [TeacherInvigilationController::class, 'removeAssignment'])
            ->whereNumber('examId')->whereNumber('teacherId');

        Route::get('/teaching/incidents', [TeacherInvigilationController::class, 'incidents']);
        Route::get('/teaching/incidents/{incidentId}', [TeacherInvigilationController::class, 'incident'])->whereNumber('incidentId');
        Route::post('/teaching/incidents/{incidentId}/review', [TeacherInvigilationController::class, 'reviewIncident'])
            ->whereNumber('incidentId')
            ->middleware('throttle:60,1');

        Route::get('/teaching/reports', [TeacherInvigilationController::class, 'reports']);
        Route::get('/teaching/reports/{reportId}', [TeacherInvigilationController::class, 'report'])->whereNumber('reportId');
        Route::post('/teaching/reports/{reportId}/review', [TeacherInvigilationController::class, 'reviewReport'])->whereNumber('reportId');
        Route::post('/teaching/reports/{reportId}/clarification', [TeacherInvigilationController::class, 'requestClarification'])->whereNumber('reportId');
        Route::post('/teaching/reports/{reportId}/acknowledge', [TeacherInvigilationController::class, 'acknowledge'])->whereNumber('reportId');
        Route::get('/teaching/reports/{reportId}/export', [TeacherInvigilationController::class, 'exportReport'])->whereNumber('reportId');
        Route::get('/teaching/reports/{reportId}/pdf', [TeacherInvigilationController::class, 'exportReportPdf'])->whereNumber('reportId');

        /* ── Examination administrator ──────────────────────────── */
        Route::middleware('roles:admin')->group(function () {
            Route::get('/admin/assignments', [AdminInvigilationController::class, 'assignments']);
            Route::get('/admin/incidents', [AdminInvigilationController::class, 'incidents']);
            Route::post('/admin/incidents/{incidentId}/decision', [AdminInvigilationController::class, 'decide'])
                ->whereNumber('incidentId')
                ->middleware('throttle:30,1');
            Route::get('/admin/audit', [AdminInvigilationController::class, 'audit']);
        });
    });
