<?php

use App\Http\Controllers\Api\V1\Question\QuestionController;
use App\Http\Controllers\Api\V1\Question\QuestionOptionController;
use App\Http\Controllers\Api\V1\Question\QuestionStatisticsController;
use App\Http\Controllers\Api\V1\Question\QuestionFeedbackController;
use App\Http\Controllers\Api\V1\Question\StudentAnswerController;
use App\Http\Controllers\Api\V1\Question\StudentQuestionStatsController;
use App\Http\Controllers\Api\V1\Question\AdminQuestionStatsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Question Routes - V1
|--------------------------------------------------------------------------
*/

// ---------- SECURITY ----------
// Question-bank reads previously lived in a public block and returned raw
// models (options with is_correct, answer, explanation) — the whole bank
// with answer keys was downloadable by anyone. The student exam flow gets
// its questions through /exams/public/{id}/questions (keys stripped); these
// bank endpoints are CMS tooling and therefore require a staff role.
// Moved into the multi-role group below.

// ---------- MULTI-ROLE CRUD ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    // Question-bank reads (CMS tooling) — see SECURITY note above.
    Route::get('/questions/{id}/related', [QuestionController::class, 'getWithRelated']);
    Route::get('/questions', [QuestionController::class, 'index']);
    Route::get('/questions/top-five', [QuestionController::class, 'getTopFive']);
    Route::get('/questions/topic/{topicId}', [QuestionController::class, 'getByTopic']);
    Route::get('/questions/type/{type}', [QuestionController::class, 'getByType']);
    Route::get('/questions/approved', [QuestionController::class, 'getApproved']);
    Route::get('/questions/search', [QuestionController::class, 'search']);
    Route::get('/questions/random', [QuestionController::class, 'getRandom']);
    Route::get('/questions/pending', [QuestionController::class, 'getPending']);
    Route::get('/questions/creator/{creatorId}', [QuestionController::class, 'getByCreator']);
    Route::get('/questions/with-options', [QuestionController::class, 'getWithOptions']);
    Route::get('/questions/without-options', [QuestionController::class, 'getWithoutOptions']);
    Route::get('/questions/statistics', [QuestionController::class, 'getStatistics']);
    Route::get('/questions/exam-prep', [QuestionController::class, 'getForExamPrep']);
    Route::get('/questions/topic-analytics', [QuestionController::class, 'getQuestionsByTopicAnalytics']);
    Route::get('/questions/topic/{topicId}/all', [QuestionController::class, 'getTopicQuestions']);

    Route::post('/questions', [QuestionController::class, 'store']);
    Route::post('/questions/multiple', [QuestionController::class, 'storeMultiple']);
    Route::post('/questions/bulk-image-upload', [QuestionController::class, 'bulkImageUpload']);
    Route::put('/questions/{id}', [QuestionController::class, 'update']);
    Route::delete('/questions/{id}', [QuestionController::class, 'destroy']);
    Route::put('/questions/{id}/approve', [QuestionController::class, 'approve']);
    Route::put('/questions/{id}/reject', [QuestionController::class, 'reject']);
    // AI-powered question improvement — strict rate limit (10 req/min)
    Route::post('/questions/{id}/improve', [QuestionController::class, 'improve'])
        ->middleware('throttle:ai');

    Route::get('/content/questions', [QuestionController::class, 'index']);
    Route::apiResource('questions', QuestionController::class)->only(['show']);

    Route::post('/questions/bulk-approve', [QuestionController::class, 'bulkApprove']);
    Route::post('/questions/bulk-reject', [QuestionController::class, 'bulkReject']);
    Route::post('/questions/bulk-update-metadata', [QuestionController::class, 'bulkUpdateMetadata']);
});

// ---------- QUESTION OPTIONS ----------
Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::post('/question-options', [QuestionOptionController::class, 'store']);
    Route::put('/question-options/{id}', [QuestionOptionController::class, 'update']);
    Route::delete('/question-options/{id}', [QuestionOptionController::class, 'destroy']);

    Route::get('/content/question-options', [QuestionOptionController::class, 'index']);
    Route::get('/question-options/question/{questionId}', [QuestionOptionController::class, 'getByQuestion']);
    Route::get('/question-options/correct/{questionId}', [QuestionOptionController::class, 'getCorrectOptions']);
    Route::get('/question-options/incorrect/{questionId}', [QuestionOptionController::class, 'getIncorrectOptions']);
    Route::get('/question-options/exam/{questionId}', [QuestionOptionController::class, 'getForExam']);
    Route::get('/question-options/search', [QuestionOptionController::class, 'search']);
    Route::get('/question-options/statistics', [QuestionOptionController::class, 'getStatistics']);
    Route::get('/question-options/validate/{questionId}', [QuestionOptionController::class, 'validateQuestionOptions']);
    Route::apiResource('question-options', QuestionOptionController::class)->only(['show']);
});

// ---------- QUESTION STATISTICS (Teacher) ----------
Route::middleware(['auth:sanctum', 'role:teacher'])->group(function () {
    Route::get('/teacher/questions/{questionId}/statistics', [QuestionStatisticsController::class, 'getQuestionStats']);
    Route::get('/teacher/exams/{examId}/question-statistics', [QuestionStatisticsController::class, 'getExamQuestionStats']);
    Route::get('/teacher/statistics/difficulty-overview', [QuestionStatisticsController::class, 'getDifficultyOverview']);
    Route::get('/teacher/exams/{examId}/questions/{questionId}/student-answers', [QuestionStatisticsController::class, 'getQuestionStudentAnswers']);
});

// ---------- QUESTION FEEDBACK (Student) ----------
Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::post('/student/questions/feedback', [QuestionFeedbackController::class, 'store']);
    Route::get('/student/questions/feedback', [QuestionFeedbackController::class, 'myFeedback']);
});

// ---------- STUDENT ANSWERS ----------
Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::get('/student/answers', [StudentAnswerController::class, 'getMyAnswers']);
    Route::get('/student/answers/performance', [StudentAnswerController::class, 'getMyPerformance']);
    Route::post('/student/answers/submit', [StudentAnswerController::class, 'submitAnswer'])
        ->middleware('throttle:60,1');
});

// Practice-check endpoint: returns correct answer + explanation, so it must
// never be callable anonymously (it previously leaked keys for any question
// ID without auth). Student-only + throttled.
Route::middleware(['auth:sanctum', 'role:student'])->group(function () {
    Route::post('/questions/{id}/submit-answer', [QuestionController::class, 'submitAnswer'])
        ->middleware('throttle:20,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('student-answers', StudentAnswerController::class)->only(['show']);
});

// ---------- STUDENT QUESTION STATS ----------
Route::middleware(['auth:sanctum', 'role:student'])->prefix('student')->group(function () {
    Route::get('/questions/{questionId}/stats', [StudentQuestionStatsController::class, 'getQuestionStats']);
    Route::post('/questions/{questionId}/hint', [StudentQuestionStatsController::class, 'trackHint']);
    Route::post('/questions/{questionId}/ai-explanation', [StudentQuestionStatsController::class, 'trackAiExplanation']);
    Route::post('/questions/{questionId}/bookmark', [StudentQuestionStatsController::class, 'trackBookmark']);
    Route::post('/questions/{questionId}/report', [StudentQuestionStatsController::class, 'trackReport']);
});

// ---------- ADMIN QUESTION STATS ----------
Route::middleware(['auth:sanctum', 'role:admin'])->prefix('admin')->group(function () {
    Route::get('/questions/{questionId}/stats', [AdminQuestionStatsController::class, 'getQuestionStats']);
    Route::get('/questions/stats/overview', [AdminQuestionStatsController::class, 'getOverview']);
    Route::get('/questions/stats/hardest', [AdminQuestionStatsController::class, 'getHardestQuestions']);
});
