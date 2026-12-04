<?php

use App\Http\Controllers\AdController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DeltaSyncController;
use App\Http\Controllers\ExamAttemptController;
use App\Http\Controllers\ExamCategoryController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamShuffleController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\MilestoneController;
use App\Http\Controllers\PaymentAccountController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PlatformStatsController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PublicExamController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\PassageController;
use App\Http\Controllers\QuestionFeedbackController;
use App\Http\Controllers\AIExplanationController;
use App\Http\Controllers\QuestionOptionController;
use App\Http\Controllers\QuestionStatisticsController;
use App\Http\Controllers\UserActivityLogController;
use App\Http\Controllers\StudentAnswerController;
use App\Http\Controllers\StudentExamPreferenceController;
use App\Http\Controllers\StudentPerformanceController;
use App\Http\Controllers\StudentTestimonialController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TeacherExamAssignmentController;
use App\Http\Controllers\TeacherExamController;
use App\Http\Controllers\TeacherResultsController;
use App\Http\Controllers\TeacherStudentController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\GamificationController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\PointsLeaderboardController;
use App\Http\Controllers\Admin\GamificationSettingsController;
use App\Http\Controllers\CourseController;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\CollegeController;
use App\Http\Controllers\HomepageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\NotificationController;

// SECURITY: Debug routes only accessible when APP_DEBUG is true
if (config('app.debug')) {
    Route::get('/debug/sanitize-db', function () {
    $tables = [
        'exams' => ['created_at', 'updated_at'],
        'questions' => ['created_at', 'updated_at'],
        'topics' => ['created_at', 'updated_at'],
        'passages' => ['created_at', 'updated_at'],
        'exam_categories' => ['created_at', 'updated_at'],
        'departments' => ['created_at', 'updated_at'],
        'colleges' => ['created_at', 'updated_at'],
        'users' => ['created_at', 'updated_at', 'premium_expires_at'],
        'exam_attempts' => ['created_at', 'updated_at', 'start_time', 'end_time'],
        'student_answers' => ['created_at', 'updated_at'],
        'question_options' => ['created_at', 'updated_at'],
        'scholarships' => ['created_at', 'updated_at', 'deadline'],
        'subscription_payments' => ['created_at', 'updated_at'],
        'subscriptions' => ['created_at', 'updated_at', 'start_date', 'end_date'],
    ];

    $results = [];
    foreach ($tables as $table => $columns) {
        if (!\Illuminate\Support\Facades\Schema::hasTable($table)) continue;
        foreach ($columns as $column) {
            if (!\Illuminate\Support\Facades\Schema::hasColumn($table, $column)) continue;
            $count = \Illuminate\Support\Facades\DB::table($table)
                ->where($column, '0000-00-00 00:00:00')
                ->orWhere($column, '0000-00-00')
                ->update([$column => now()]);
            if ($count > 0) $results[$table.'.'.$column] = $count;
        }
    }
    return response()->json(['success' => true, 'sanitized' => $results]);
    });
}


/* |-------------------------------------------------------------------------- | API ROUTES - ORGANIZED BY ACCESS LEVEL |-------------------------------------------------------------------------- | | This file organizes API endpoints by their access permissions: | 1. PUBLIC - No authentication required | 2. AUTHENTICATED - All logged in users | 3. STUDENT - Student role only | 4. ENCODER - Encoder role only | 5. ADMIN - Admin role only | 6. MULTI-ROLE - Accessible by multiple roles | | SECURITY: Rate limiting applied to sensitive endpoints | Middleware: ['sanctum', 'auth:api'] for stateful + token auth | */

// ==============================================================
// 1. PUBLIC ROUTES - No Authentication Required
// ==============================================================

// NOTE: Health check is handled in routes/api.php (single source of truth)
// Duplicate health endpoint removed to avoid route conflicts.
// CORS preflight is handled by Laravel's built-in HandleCors middleware.

Route::get('/general/info', [UserController::class, 'generalInfo']);

// Aggregated homepage bundle (single request for Next.js landing page)
Route::get('/homepage', [HomepageController::class, 'index']);

// ---------- PLATFORM STATS (Public) ----------
Route::get('/platform-stats', [PlatformStatsController::class, 'index']);

// ---------- ACADEMIC DATA (Public) ----------
Route::get('/dept-list', function () {
    $departments = \Illuminate\Support\Facades\Cache::remember(
        'ofijan_' . config('app.env', 'production') . '_dept_list_v3',
        3600,
        function () {
            $departments = \App\Models\Department::orderBy('name')
                ->with(['college', 'exams.category'])
                ->withCount('exams as exams_count')
                ->withCount('studyMaterials as materials_count')
                ->withCount('blueprints as blueprints_count')
                ->get();

            // Premium-ready decoration: one grouped query for ALL departments
            // (no per-department count round-trips). Each row carries the
            // available-question count so selectors can badge the departments
            // whose pool reached the Premium threshold.
            $min = \App\Services\PremiumEligibilityService::minQuestions();
            $counts = \App\Services\PremiumEligibilityService::availableCountsByDepartment();
            foreach ($departments as $dept) {
                $available = $counts[$dept->id] ?? 0;
                $dept->premium_available_questions = $available;
                $dept->premium_min_questions = $min;
                $dept->premium_eligible = $available >= $min;
            }

            return $departments;
        }
    );

    return response()->json($departments)
        ->header('Cache-Control', 'public, max-age=3600, s-maxage=3600');
});
Route::get('/departments/public', function () {
    try {
        $departments = \Illuminate\Support\Facades\Cache::remember(
            'ofijan_' . config('app.env', 'production') . '_departments_public',
            3600,
            fn () => \App\Models\Department::orderBy('name')
                ->with(['college'])
                ->withCount('exams')
                ->get()
        );

        return response()->json([
            'success' => true,
            'data' => $departments
        ])->header('Cache-Control', 'public, max-age=3600, s-maxage=3600');
    } catch (\Exception $e) {
        \Illuminate\Support\Facades\Log::error('Failed to fetch departments: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => 'Failed to load departments',
            'error' => $e->getMessage()
        ], 500);
    }
});
Route::get('/departments', [DepartmentController::class, 'index']);
Route::get('/departments/list-all', [DepartmentController::class, 'listAll']);
Route::get('/departments/{id}', [DepartmentController::class, 'show']);
Route::get('/colleges', [CollegeController::class, 'index']);
Route::get('/colleges/list-all', [CollegeController::class, 'listAll']);
Route::get('/colleges/{id}', [CollegeController::class, 'show']);
Route::get('/colleges/{id}/departments', [DepartmentController::class, 'indexByCollege']);
Route::get('/topics', [TopicController::class, 'index']);
Route::get('/topics/{id}', [TopicController::class, 'show']);
Route::get('/topics/grouped', [TopicController::class, 'getGrouped']);

// ---------- CURRICULUM HIERARCHY (Public) ----------
// All curriculum routes moved to routes/curriculum.php

// Chapter questions
Route::get('/chapters/{id}/questions', [QuestionController::class, 'getByChapter']);

// Topic questions (already exists as /questions/topic/{topicId})
Route::get('/topics/{id}/questions', [QuestionController::class, 'getByTopic']);

// SubTopic questions
Route::get('/subtopics/{id}/questions', [QuestionController::class, 'getBySubTopic']);

// ---------- UNIVERSITY SYSTEM ----------
// Moved to routes/api/v1/university.php — removed from legacy to prevent duplicate routes.

Route::get('/passages', [\App\Http\Controllers\PassageController::class, 'index']);
Route::get('/passages/list-all', [\App\Http\Controllers\PassageController::class, 'listAll']);
Route::get('/passages/{id}', [\App\Http\Controllers\PassageController::class, 'show']);
Route::get('/passages/{id}/questions', [\App\Http\Controllers\PassageController::class, 'getQuestions']);

// ---------- TELEGRAM WEBHOOK (Public) ----------
// Accessible by Telegram without auth tokens.
Route::post('/telegram/webhook', [\App\Http\Controllers\TelegramWebhookController::class, 'handleWebhook']);
Route::get('/telegram/set-webhook', [\App\Http\Controllers\TelegramWebhookController::class, 'setWebhook']);

// SECURITY: Debug route only accessible when APP_DEBUG is true
if (config('app.debug')) {
    Route::get('/debug/tables', function () {
        try {
            return response()->json([
                'status' => 'ok',
                'table_counts' => [
                    'users' => DB::table('users')->count(),
                    'exam_categories' => DB::table('exam_categories')->count(),
                    'exams' => DB::table('exams')->count(),
                    'questions' => DB::table('questions')->count(),
                    'student_activity_logs' => DB::table('student_activity_logs')->count(),
                    'exam_attempts' => DB::table('exam_attempts')->count(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    });
}

// ---------- AUTHENTICATION (Public) ----------
// SECURITY: Enhanced rate limiting to prevent brute force attacks
// Uses named rate limiters defined in RouteServiceProvider
Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:register');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

// Password reset (enhanced rate limiting)
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password');

// Legacy mirrors for the authed password endpoints. The frontend's apiClient
// and the Next.js auth proxy call these UNVERSIONED paths; without them the
// current backend answers 405. Mirrors the versioned group in v1/auth.php.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/change-password', [AuthController::class, 'changePassword']);
    Route::post('/set-password', [AuthController::class, 'setPassword'])->middleware('throttle:5,1');
});

// ---------- GOOGLE OAUTH (Public) ----------
Route::get('/auth/google', [GoogleAuthController::class, 'redirectToGoogle']);
Route::get('/auth/google/callback', [GoogleAuthController::class, 'handleGoogleCallback']);
Route::post('/auth/google/mobile', [GoogleAuthController::class, 'handleGoogleMobile']);

// ---------- GAMIFICATION - PUBLIC REFERRAL ----------
Route::post('/referral/register', [GamificationController::class, 'registerWithReferral']);

// ---------- PUBLIC EXAMS (Public) ----------
// Public exam browsing
// IMPORTANT: Specific routes must come BEFORE parameterized routes
Route::get('/exams/public', [PublicExamController::class, 'index']);
Route::get('/exams/public/categories', [PublicExamController::class, 'getCategories']);
Route::get('/exams/public/category/{categoryId}', [PublicExamController::class, 'getByCategory']);
Route::get('/exams/public/{id}', [PublicExamController::class, 'show']);
// Question delivery — GATED (guest budget + department + premium preview).
// These unversioned mirrors are exactly what the SPA falls back to, so they
// must enforce the same rules as /api/v1 or the 10-question guest budget and
// the department wall could be bypassed by calling them directly.
Route::get('/exams/public/{id}/questions', [PublicExamController::class, 'getQuestions'])
    ->middleware(['department', 'exam.access', 'throttle:exam-content']);
Route::get('/exams/{id}/questions', [ExamController::class, 'getWithQuestions'])
    ->middleware(['department', 'exam.access']);
Route::get('/exams/{id}/full', [ExamController::class, 'full'])
    ->middleware(['department', 'exam.access']);
Route::get('/exams/question/by-exam/{id}', [QuestionController::class, 'indexByExam'])
    ->middleware(['department', 'exam.access']);
Route::get('/exams', [ExamController::class, 'index']);
Route::get('/exams/statistics', [ExamController::class, 'getWithStatistics']);
Route::get('/exams/{id}', [ExamController::class, 'show']);
Route::get('/exam-categories', [ExamCategoryController::class, 'index']);
// SECURITY: question-bank reads previously returned raw models with answer
// keys to anonymous callers, and question DELETEs were public. CMS calls
// these through its authenticated proxy, so require a staff role.
Route::middleware(['auth:sanctum', 'roles:admin,encoder,teacher'])->group(function () {
    Route::get('/questions', [QuestionController::class, 'index']);
    Route::get('/questions/topic/{topicId}', [QuestionController::class, 'getByTopic']);
    Route::delete('/questions/{id}', [QuestionController::class, 'destroy']);
    Route::delete('/question-options/{id}', [QuestionOptionController::class, 'destroy']);
});
        Route::get('/admin/exams/{id}', [ExamController::class, 'show']);
        Route::apiResource('exams', ExamController::class)->only(['show']);


        // ==============================================================
        // 7. MULTI-ROLE ROUTES (Admin + Student + Teacher)
        // ==============================================================

        // Route::get('/courses', [CourseController::class, 'getCourses']);
        // Route::get('/courses/{departmentId}', [CourseController::class, 'getCourseByDepartment']);


        Route::middleware(['auth:sanctum', 'roles:admin,student,teacher'])->group(
            function () {
                // Teacher-specific endpoints
                Route::get('/teacher/topics/{topicId}/questions', [TeacherExamController::class, 'getTopicQuestions'])
                    ->middleware('roles:admin,teacher'); // answer keys — never for students

                // Reports and analytics
                Route::get('/reports/performance', [AdminController::class, 'getDashboardStats']);

                // Student Performance & Challenge
                Route::get('/student/performance', [StudentPerformanceController::class, 'getPerformanceOverview']);
                Route::get('/student/performance/topics', [StudentPerformanceController::class, 'getPerformanceTopics']);
                Route::get('/performance/me', [StudentPerformanceController::class, 'getMyPerformance']);
                Route::get('/performance/student/{studentId}', [StudentPerformanceController::class, 'getStudentPerformance']);
                Route::get('/performance/challenge', [StudentPerformanceController::class, 'getMyChallengeQuestions']);
                Route::get('/performance/topics/search', [StudentPerformanceController::class, 'searchMyTopicPerformance']);
                Route::get('/performance/question-types', [StudentPerformanceController::class, 'getQuestionTypeAnalysis']);

                // Exam Attempts
                Route::get('/exam-attempts/by-day-of-week', [ExamAttemptController::class, 'getByDayOfWeek']);
                Route::get('/exam-attempts/exam/{examId}', [ExamAttemptController::class, 'examAttempts']);
                Route::get('/exam-attempts/{id}/events', [ExamAttemptController::class, 'getEvents']);

                // View exam attempts (admin) / own attempts (student via secure route)
                Route::apiResource('exam-attempts', ExamAttemptController::class)->only(['index', 'show']);
                Route::apiResource('student-answers', StudentAnswerController::class)->only(['show']);

                Route::get('/exams/{id}/question-analytics', [ExamAttemptController::class, 'getQuestionAnalytics']);

                // ==============================================================
                // CURRICULUM SYSTEM (read ΓÇö admin, student, teacher)
                // All curriculum routes are registered publicly above (line ~218)
                // ==============================================================

                // ==============================================================
                // BLUEPRINT SYSTEM (read)
                // ==============================================================
                Route::prefix('blueprints')->group(function () {
                    Route::get('/department/{departmentId}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'index']);
                    Route::get('/tree/{departmentId}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'tree']);
                    Route::get('/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'show']);
                    Route::get('/{id}/coverage', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'coverage']);
                });

                // ==============================================================
                // WEAKNESS DETECTION & STUDY PRESCRIPTIONS
                // ==============================================================
                Route::prefix('weaknesses')->group(function () {
                    Route::get('/', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'weaknesses']);
                    Route::post('/refresh', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'refreshWeaknesses']);
                });

                Route::prefix('prescriptions')->group(function () {
                    Route::post('/generate', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'generatePrescription']);
                    Route::get('/latest', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'latestPrescription']);
                    Route::get('/history', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'prescriptionHistory']);
                    Route::get('/{id}', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'showPrescription']);
                    Route::post('/{id}/complete', [\App\Http\Controllers\Api\Curriculum\PrescriptionController::class, 'markCompleted']);
                });

                // ==============================================================
                // TEST GENERATOR
                // ==============================================================
                Route::post('/test-generator/from-blueprint', [\App\Http\Controllers\Api\Curriculum\TestGeneratorController::class, 'fromBlueprint']);
                Route::post('/test-generator/from-weakness', [\App\Http\Controllers\Api\Curriculum\TestGeneratorController::class, 'fromWeakness']);

                // ==============================================================
                // TEACHER ROUTES
                // ==============================================================
                // SECURITY: this subgroup previously inherited the parent
                // group's `roles:admin,student,teacher`, letting STUDENTS
                // create exams and import student accounts. The nested
                // middleware re-gates it to staff only.
                Route::prefix('teacher')->middleware('roles:admin,teacher')->group(function () {
                    // Dashboard
                    Route::get('/dashboard', [\App\Http\Controllers\TeacherResultsController::class, 'dashboard']);

                    // Exams CRUD
                    Route::get('/exams', [\App\Http\Controllers\TeacherExamController::class, 'index']);
                    Route::post('/exams', [\App\Http\Controllers\TeacherExamController::class, 'store']);
                    Route::get('/exams/{id}', [\App\Http\Controllers\TeacherExamController::class, 'show']);
                    Route::put('/exams/{id}', [\App\Http\Controllers\TeacherExamController::class, 'update']);
                    Route::delete('/exams/{id}', [\App\Http\Controllers\TeacherExamController::class, 'destroy']);
                    Route::put('/exams/{examId}/time', [\App\Http\Controllers\TeacherExamController::class, 'updateTime']);
                    // Lifecycle transitions (draft/ready/started/completed/cancelled/archived)
                    Route::put('/exams/{examId}/status', [\App\Http\Controllers\TeacherExamController::class, 'updateStatus']);
                    // Teacher-scoped time extension for Real Exam attempts
                    Route::post('/exams/{examId}/extend-time', [\App\Http\Controllers\Api\V1\Exam\ExamAttemptController::class, 'teacherExtendTime']);

                    // Exam questions
                    Route::post('/exams/{examId}/questions', [\App\Http\Controllers\TeacherExamController::class, 'addQuestions']);
                    Route::delete('/exams/{examId}/questions/{questionId}', [\App\Http\Controllers\TeacherExamController::class, 'removeQuestion']);

                    // Topics & categories
                    Route::get('/topics', [\App\Http\Controllers\TeacherExamController::class, 'getTopics']);
                    Route::get('/categories', [\App\Http\Controllers\TeacherExamController::class, 'getCategories']);

                    // Students CRUD
                    Route::get('/students', [\App\Http\Controllers\TeacherStudentController::class, 'index']);
                    Route::post('/students', [\App\Http\Controllers\TeacherStudentController::class, 'store']);
                    Route::post('/students/import', [\App\Http\Controllers\TeacherStudentController::class, 'import']);
                    Route::delete('/students/{studentId}', [\App\Http\Controllers\TeacherStudentController::class, 'destroy']);
                    Route::get('/students/search', [\App\Http\Controllers\TeacherStudentController::class, 'search']);

                    // Exam assignments
                    Route::post('/exams/{examId}/assign-students', [\App\Http\Controllers\TeacherExamAssignmentController::class, 'assignStudents']);
                    Route::post('/exams/{examId}/assign-all', [\App\Http\Controllers\TeacherExamAssignmentController::class, 'assignAllStudents']);
                    Route::get('/exams/{examId}/assigned-students', [\App\Http\Controllers\TeacherExamAssignmentController::class, 'getAssignedStudents']);
                    Route::delete('/exams/{examId}/students/{studentId}', [\App\Http\Controllers\TeacherExamAssignmentController::class, 'unassignStudent']);
                    Route::get('/students/{studentId}/exams', [\App\Http\Controllers\TeacherExamAssignmentController::class, 'getStudentExams']);

                    // Results
                    Route::get('/exams/{examId}/results', [\App\Http\Controllers\TeacherResultsController::class, 'getExamResults']);
                    Route::get('/exams/{examId}/students/{studentId}/result', [\App\Http\Controllers\TeacherResultsController::class, 'getStudentResult']);
                    Route::get('/exams/{examId}/pending-students', [\App\Http\Controllers\TeacherResultsController::class, 'getPendingStudents']);
                    Route::get('/students/{studentId}/results', [\App\Http\Controllers\TeacherResultsController::class, 'getStudentAllResults']);
                });
            }
        );

        // ==============================================================  
        // 8. ALL AUTHENTICATED USERS (admin, encoder, student, teacher)
        // ==============================================================

        Route::middleware(['auth:sanctum', 'roles:admin,encoder,student,teacher'])->group(
            function () {
                // Exam Questions Management
                Route::post('/exam-questions/batch', [\App\Http\Controllers\ExamQuestionController::class, 'batchAdd']);

                // Exam Shuffle Management
                Route::get('/exam-shuffle/{examId}/rules', [ExamShuffleController::class, 'getQuestionRules']);
                Route::post('/exam-shuffle/{examId}/rules', [ExamShuffleController::class, 'saveQuestionRule']);
                Route::get('/questions/{question}/shuffle-rule', [\App\Http\Controllers\QuestionController::class, 'getShuffleRule']);

                // Visualization Routes (backward compatibility)
                Route::prefix('visualization')->group(function () {
                    Route::post('/question/{id}/generate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'generateForQuestion']);
                });

                Route::middleware(['auth:sanctum'])->prefix('visualization')->group(function () {
                    Route::get('/question/{id}', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'getByQuestion']);
                    Route::post('/question/{id}/regenerate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'regenerateForQuestion']);
                    Route::delete('/question/{id}', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'deleteForQuestion']);
                    Route::post('/batch-generate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'batchGenerate']);
                    Route::post('/exam/{examId}/generate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'generateForExam']);
                    Route::post('/chapter/{chapterId}/generate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'generateForChapter']);
                    Route::post('/subject/{courseId}/generate', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'generateForSubject']);
                    Route::post('/import/{documentId}', [\App\Http\Controllers\Api\V1\Visualization\VisualizationController::class, 'generateForImport']);
                });

                // Study Plans
                // IMPORTANT: Literal routes must come BEFORE apiResource to prevent
                // 'dashboard', 'statistics', etc. from matching {studyPlan}.
                Route::get('study-plans/statistics', [\App\Http\Controllers\Api\StudyPlanController::class, 'statistics']);
                Route::get('study-plans/dashboard', [\App\Http\Controllers\Api\StudyPlanController::class, 'dashboard']);
                Route::apiResource('study-plans', \App\Http\Controllers\Api\StudyPlanController::class);

                // Student plans alias (for frontend routing)
                Route::get('student-plans', [\App\Http\Controllers\Api\StudyPlanController::class, 'index']);
                Route::get('study-plans/{id}/progress', [\App\Http\Controllers\Api\StudyPlanController::class, 'progress']);
                Route::post('study-plans/{studyPlan}/pause', [\App\Http\Controllers\Api\StudyPlanController::class, 'pause']);
                Route::post('study-plans/{studyPlan}/resume', [\App\Http\Controllers\Api\StudyPlanController::class, 'resume']);
                
                // Study Plan Targets
                Route::get('study-plans/{study_plan}/targets', [\App\Http\Controllers\Api\StudyPlanTargetController::class, 'index']);
                Route::post('study-plans/{study_plan}/targets', [\App\Http\Controllers\Api\StudyPlanTargetController::class, 'store']);
                Route::delete('study-plan-targets/{id}', [\App\Http\Controllers\Api\StudyPlanTargetController::class, 'destroy']);

                // Study Plan Availability
                Route::get('study-plans/{study_plan}/availabilities', [\App\Http\Controllers\Api\StudyPlanAvailabilityController::class, 'index']);
                Route::post('study-plans/{study_plan}/availabilities', [\App\Http\Controllers\Api\StudyPlanAvailabilityController::class, 'store']);
                Route::put('study-plans/{study_plan}/availabilities/{id}', [\App\Http\Controllers\Api\StudyPlanAvailabilityController::class, 'update']);
                Route::delete('study-plans/{study_plan}/availabilities/{id}', [\App\Http\Controllers\Api\StudyPlanAvailabilityController::class, 'destroy']);

                // Study Plan Tasks
                Route::get('study-plans/{study_plan}/tasks', [\App\Http\Controllers\Api\StudyPlanController::class, 'tasks']);
                Route::post('study-plans/{study_plan}/generate-tasks', [\App\Http\Controllers\Api\StudyPlanController::class, 'regenerateTasks']);
                Route::get('study-plan-tasks/{id}', [\App\Http\Controllers\Api\StudyPlanTaskController::class, 'show']);
                Route::post('study-plan-tasks/{id}/complete', [\App\Http\Controllers\Api\StudyPlanTaskController::class, 'markComplete']);
                Route::post('study-plan-tasks/{id}/skip', [\App\Http\Controllers\Api\StudyPlanTaskController::class, 'markSkip']);
                Route::get('study-plan-tasks/{id}/materials', [\App\Http\Controllers\Api\StudyPlanTaskController::class, 'materials']);

                // Study Plan Notifications
                Route::get('study-plan-notifications', [\App\Http\Controllers\Api\StudyPlanNotificationController::class, 'index']);
                Route::post('study-plan-notifications/{id}/read', [\App\Http\Controllers\Api\StudyPlanNotificationController::class, 'markRead']);

                // Study Materials
                Route::post('study-materials/upload', [\App\Http\Controllers\StudyMaterialController::class, 'upload']);
                Route::get('study-materials/search', [\App\Http\Controllers\StudyMaterialController::class, 'search']);
                Route::get('study-materials/hierarchy', [\App\Http\Controllers\StudyMaterialController::class, 'getByHierarchy']);
                Route::get('study-materials/short-notes', [\App\Http\Controllers\StudyMaterialController::class, 'getShortNotes']);
                Route::get('study-materials/weak-area-recommendations', [\App\Http\Controllers\StudyMaterialController::class, 'getWeakAreaRecommendations']);
                Route::post('study-materials/{id}/track-view', [\App\Http\Controllers\StudyMaterialController::class, 'trackView']);
                Route::post('study-materials/{id}/track-download', [\App\Http\Controllers\StudyMaterialController::class, 'trackDownload']);

                // Study Sessions
                Route::post('study-sessions/start', [\App\Http\Controllers\StudySessionController::class, 'start']);
                Route::post('study-sessions/{id}/end', [\App\Http\Controllers\StudySessionController::class, 'end']);
                Route::post('study-sessions/{id}/heartbeat', [\App\Http\Controllers\StudySessionController::class, 'heartbeat']);
                Route::post('study-sessions/{id}/pause', [\App\Http\Controllers\StudySessionController::class, 'pause']);
                Route::post('study-sessions/{id}/progress', [\App\Http\Controllers\StudySessionController::class, 'progress']);
                Route::post('study-sessions/track-material-view', [\App\Http\Controllers\StudySessionController::class, 'trackMaterialView']);
                Route::post('study-sessions/track-pdf-open', [\App\Http\Controllers\StudySessionController::class, 'trackPdfOpen']);
                Route::post('study-sessions/track-video-view', [\App\Http\Controllers\StudySessionController::class, 'trackVideoView']);
                Route::get('study-sessions', [\App\Http\Controllers\StudySessionController::class, 'index']);
                Route::get('study-sessions/statistics', [\App\Http\Controllers\StudySessionController::class, 'statistics']);
                Route::get('study-sessions/task/{taskId}/statistics', [\App\Http\Controllers\StudySessionController::class, 'taskStatistics']);
                Route::get('study-sessions/task/{taskId}/check-requirements', [\App\Http\Controllers\StudySessionController::class, 'checkRequirements']);

                // Subscription Plans (Public - for students to see available plans)
                Route::get('subscription-plans', [\App\Http\Controllers\Api\SubscriptionPlanController::class, 'index']);
                
                // Payment Accounts (Public - for students to see payment options)
                Route::get('payment-accounts', [\App\Http\Controllers\Api\PaymentAccountController::class, 'index']);
                
                // Subscription Payments (Student)
                Route::post('subscription-payments', [\App\Http\Controllers\Api\SubscriptionPaymentController::class, 'store']);
                Route::get('subscription-payments/my', [\App\Http\Controllers\Api\SubscriptionPaymentController::class, 'myPayments']);
                
                // Admin Subscription Payments
                Route::prefix('admin')->group(function () {
                    Route::get('subscription-payments', [\App\Http\Controllers\Api\AdminSubscriptionPaymentController::class, 'index']);
                    Route::get('subscription-payments/{id}', [\App\Http\Controllers\Api\AdminSubscriptionPaymentController::class, 'show']);
                    Route::post('subscription-payments/{id}/approve', [\App\Http\Controllers\Api\AdminSubscriptionPaymentController::class, 'approve']);
                    Route::post('subscription-payments/{id}/reject', [\App\Http\Controllers\Api\AdminSubscriptionPaymentController::class, 'reject']);
                });
                
                // Study Quizzes
                Route::post('study-plan-tasks/{id}/generate-quiz', [\App\Http\Controllers\Api\StudyQuizController::class, 'generateQuiz']);
                Route::post('study-quizzes/{id}/submit', [\App\Http\Controllers\Api\StudyQuizController::class, 'submitQuiz']);
                Route::get('study-quizzes/{id}/result', [\App\Http\Controllers\Api\StudyQuizController::class, 'getQuizResult']);

                // Study Mastery Engine
                Route::post('study-mastery/calculate', [\App\Http\Controllers\Api\MasteryController::class, 'calculate']);
                Route::get('study-mastery/profile', [\App\Http\Controllers\Api\MasteryController::class, 'profile']);
                Route::get('study-mastery/by-course', [\App\Http\Controllers\Api\MasteryController::class, 'byCourse']);
                Route::get('study-mastery/by-topic', [\App\Http\Controllers\Api\MasteryController::class, 'byTopic']);
                Route::get('study-mastery/student/{studentId}', [\App\Http\Controllers\Api\MasteryController::class, 'studentMastery']);

                // AI Learning Profile
                Route::post('study-profile/build', [\App\Http\Controllers\Api\LearningProfileController::class, 'build']);
                Route::get('study-profile', [\App\Http\Controllers\Api\LearningProfileController::class, 'index']);
                Route::get('study-profile/knowledge-map', [\App\Http\Controllers\Api\LearningProfileController::class, 'knowledgeMap']);
                Route::get('study-profile/priorities', [\App\Http\Controllers\Api\LearningProfileController::class, 'priorities']);
                Route::get('study-profile/student/{studentId}', [\App\Http\Controllers\Api\LearningProfileController::class, 'studentProfile']);

                // Adaptive Learning Engine
                Route::post('study-adaptive/process-quiz/{quizId}', [\App\Http\Controllers\Api\AdaptiveLearningController::class, 'processQuiz']);
                Route::post('study-adaptive/start/{questionId}', [\App\Http\Controllers\Api\AdaptiveLearningController::class, 'startSession']);
                Route::post('study-adaptive/retry/{sessionId}', [\App\Http\Controllers\Api\AdaptiveLearningController::class, 'submitRetry']);
                Route::get('study-adaptive/sessions', [\App\Http\Controllers\Api\AdaptiveLearningController::class, 'sessions']);
                Route::get('study-adaptive/summary', [\App\Http\Controllers\Api\AdaptiveLearningController::class, 'summary']);

                // Document-based Study Plans
                Route::post('study-plans/from-document/{materialId}', [\App\Http\Controllers\Api\DocumentPlanController::class, 'generate']);

                // Telegram Study Notifications
                Route::post('study-telegram/daily-summary', [\App\Http\Controllers\Api\StudyTelegramController::class, 'dailySummary']);
                Route::post('study-telegram/trigger-reminders', [\App\Http\Controllers\Api\StudyTelegramController::class, 'triggerReminders']);

                // Student Analytics
                Route::get('study-analytics', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'overview']);
                Route::get('study-analytics/quizzes', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'quizSummary']);
                Route::get('study-analytics/study', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'studySummary']);
                Route::get('study-analytics/topics', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'topicMastery']);
                Route::get('study-analytics/areas', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'areas']);
                Route::get('study-analytics/streak', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'streak']);
                Route::get('study-analytics/weekly', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'weeklyActivity']);
                Route::get('study-analytics/trend', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'improvementTrend']);
                Route::get('study-analytics/student/{studentId}', [\App\Http\Controllers\Api\StudentAnalyticsController::class, 'forStudent']);


                // AI Learning Engine
                Route::post('study-learning/analyze/{materialId}', [\App\Http\Controllers\Api\AILearningEngineController::class, 'analyze']);
                Route::get('study-learning/material/{materialId}', [\App\Http\Controllers\Api\AILearningEngineController::class, 'show']);
                Route::get('study-learning', [\App\Http\Controllers\Api\AILearningEngineController::class, 'index']);
                Route::post('study-learning/summarize', [\App\Http\Controllers\Api\AILearningEngineController::class, 'summarize']);
                Route::post('study-learning/flashcards', [\App\Http\Controllers\Api\AILearningEngineController::class, 'flashcards']);
                Route::post('study-learning/concepts', [\App\Http\Controllers\Api\AILearningEngineController::class, 'concepts']);
                Route::post('study-learning/objectives', [\App\Http\Controllers\Api\AILearningEngineController::class, 'objectives']);
                Route::delete('study-learning/{analysisId}', [\App\Http\Controllers\Api\AILearningEngineController::class, 'destroy']);

                // Admin Study Companion endpoints
                Route::prefix('admin/study')->group(function () {
                    Route::get('plans', [\App\Http\Controllers\Api\StudyAdminController::class, 'plans']);
                    Route::get('plans/{id}', [\App\Http\Controllers\Api\StudyAdminController::class, 'planDetail']);
                    Route::delete('plans/{id}', [\App\Http\Controllers\Api\StudyPlanController::class, 'destroy']);
                    Route::get('tasks', [\App\Http\Controllers\Api\StudyAdminController::class, 'tasks']);
                    Route::get('tasks/{id}', [\App\Http\Controllers\Api\StudyAdminController::class, 'taskDetail']);
                    Route::get('sessions', [\App\Http\Controllers\Api\StudyAdminController::class, 'sessions']);
                    Route::get('quizzes', [\App\Http\Controllers\Api\StudyAdminController::class, 'quizzes']);
                    Route::get('quizzes/{id}', [\App\Http\Controllers\Api\StudyAdminController::class, 'quizDetail']);
                    //Route::get('notifications', [\App\Http\Controllers\Api\StudyAdminController::class, 'notifications']);
                    Route::get('analytics', [\App\Http\Controllers\Api\StudyAdminController::class, 'analytics']);
                    Route::get('students/{id}/insights', [\App\Http\Controllers\Api\StudyAdminController::class, 'studentInsights']);
                    Route::get('at-risk', [\App\Http\Controllers\Api\StudyAdminController::class, 'atRiskStudents']);
                    Route::get('blueprint-readiness', [\App\Http\Controllers\Api\StudyAdminController::class, 'getBlueprintReadiness']);
                });

                // Exam categories (additional read endpoints for authenticated users)
                Route::get('/exam-categories/search', [ExamCategoryController::class, 'search']);
                Route::get('/exam-categories/name/{name}', [ExamCategoryController::class, 'getByName']);
                Route::get('/exam-categories/topics-questions', [ExamCategoryController::class, 'getWithTopicsAndQuestions']);
                Route::get('/exam-categories/exams-questions', [ExamCategoryController::class, 'getWithExamsAndQuestions']);
                Route::get('/exam-categories/available-exams', [ExamCategoryController::class, 'getWithAvailableExams']);
                Route::get('/exam-categories/dashboard', [ExamCategoryController::class, 'getDashboardOverview']);
                Route::get('/exam-categories/{id}/statistics', [ExamCategoryController::class, 'getPerformanceStatistics']);

                // Topics (read ΓÇö now public, see PUBLIC section above)

                // Feedback (create/read - TODO: Create FeedbackController)
                // Route::post('/feedback', [FeedbackController::class , 'store']);
                // Route::get('/feedback/user/{userId}', [FeedbackController::class , 'getUserFeedback']);
                // Route::get('/feedback/exam/{examId}', [FeedbackController::class , 'getExamFeedback']);
                // Route::get('/feedback/question/{questionId}', [FeedbackController::class , 'getQuestionFeedback']);

                // Activity logs (create/read)
                Route::post('/activities/log', [UserActivityLogController::class, 'store']);
                Route::get('/activities/recent', [UserActivityLogController::class, 'getRecent']);
                // Alias for backward compatibility with frontend
                Route::get('/user-activity-logs/recent', [UserActivityLogController::class, 'getRecent']);
                Route::get('/user-activity-logs', [UserActivityLogController::class, 'index']);
                Route::get('/activities', [UserActivityLogController::class, 'index']);
                Route::get('/activities/student/{studentId}', [UserActivityLogController::class, 'getStudentLogs']);
                Route::get('/activities/type/{type}', [UserActivityLogController::class, 'getByType']);

                // User profile (current authenticated user)
                Route::get('/user', [AuthController::class, 'profile']);

                // Notifications
                Route::get('/notifications', [NotificationController::class, 'index']);
                Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
                Route::put('/notifications/{id}/mark-as-read', [NotificationController::class, 'markAsRead']);
                Route::put('/notifications/mark-all-as-read', [NotificationController::class, 'markAllAsRead']);
                Route::delete('/notifications/{id}', [NotificationController::class, 'destroy']);

                // Leaderboards (read)
                Route::get('/leaderboard', [LeaderboardController::class, 'index']);
                Route::get('/leaderboard/daily', [LeaderboardController::class, 'getDailyLeaderboard']);
                Route::get('/leaderboard/weekly', [LeaderboardController::class, 'getWeeklyLeaderboard']);
                Route::get('/leaderboard/monthly', [LeaderboardController::class, 'getMonthlyLeaderboard']);
                Route::get('/leaderboard/yearly', [LeaderboardController::class, 'getYearlyLeaderboard']);
                Route::get('/leaderboard/all-time', [LeaderboardController::class, 'getAllTimeLeaderboard']);
                Route::get('/leaderboard/lifetime', [LeaderboardController::class, 'getAllTimeLeaderboard']);
                Route::get('/leaderboard/exam/{examId}', [LeaderboardController::class, 'getExamLeaderboard']);
                Route::get('/leaderboard/user/{userId}', [LeaderboardController::class, 'getUserPositions']);
                Route::get('/leaderboard/top', [LeaderboardController::class, 'getTopPerformers']);
                Route::get('/leaderboard/{id}', [LeaderboardController::class, 'show']);

                // Payments (initialize/view own)
                // NOTE: 'initialize' was a typo for the controller's 'initiate' method
                // and would 500 — point it at the real handler.
                Route::post('/payments/initialize', [PaymentController::class, 'initiate']);
                Route::get('/user/payments', [PaymentController::class, 'userPayments']);

                // ==============================================================
                // 9. SUBSCRIPTION & PREMIUM ROUTES
                // ==============================================================

                // User payment flow
                Route::post('/payments/initiate', [PaymentController::class, 'initiate']);
                Route::post('/payments/upload-proof', [PaymentController::class, 'submitPaymentProof']);
                Route::post('/payments/submit-proof', [PaymentController::class, 'submitPaymentProof']);
                Route::get('/payments/my', [PaymentController::class, 'myPayments']);

                // User subscription
                Route::get('/subscriptions/my', [SubscriptionController::class, 'mySubscription']);

                // ==============================================================
                // CONTENT ROUTES (encoder/admin content management)
                // ==============================================================
                Route::prefix('content')->group(function () {
                    Route::get('/questions', [\App\Http\Controllers\QuestionController::class, 'index']);
                    Route::post('/questions', [\App\Http\Controllers\QuestionController::class, 'store']);
                    Route::put('/questions/{id}', [\App\Http\Controllers\QuestionController::class, 'update']);
                    Route::delete('/questions/{id}', [\App\Http\Controllers\QuestionController::class, 'destroy']);
                    Route::get('/exams', [\App\Http\Controllers\ExamController::class, 'index']);
                });
            }
        );

        // ==============================================================
        // ADMIN SUBSCRIPTION MANAGEMENT ROUTES
        // ==============================================================

        Route::middleware(['auth:sanctum', 'role:admin'])->group(
            function () {
                // System Settings
                Route::get('/admin/settings', [AdminController::class, 'getSettings']);
                Route::put('/admin/settings', [AdminController::class, 'updateSettings']);

                // Subscription Plan management
                Route::get('/admin/subscription-plans', [PlanController::class, 'adminIndex']);
                Route::post('/admin/subscription-plans', [PlanController::class, 'store']);
                Route::put('/admin/subscription-plans/{id}', [PlanController::class, 'update']);
                Route::delete('/admin/subscription-plans/{id}', [PlanController::class, 'destroy']);

                // Payment management
                Route::get('/admin/payments', [PaymentController::class, 'index']);
                Route::get('/admin/payments/pending', [PaymentController::class, 'pending']);
                Route::post('/admin/payments/{id}/approve', [PaymentController::class, 'approve']);
                Route::post('/admin/payments/{id}/reject', [PaymentController::class, 'reject']);

                // Payment Account management
                Route::get('/admin/payment-accounts', [PaymentAccountController::class, 'adminIndex']);
                Route::post('/admin/payment-accounts', [PaymentAccountController::class, 'store']);
                Route::put('/admin/payment-accounts/{id}', [PaymentAccountController::class, 'update']);
                Route::delete('/admin/payment-accounts/{id}', [PaymentAccountController::class, 'destroy']);

                // User premium control
                Route::post('/admin/users/{id}/make-premium', [SubscriptionController::class, 'makePremium']);
                Route::post('/admin/users/{id}/remove-premium', [SubscriptionController::class, 'removePremium']);
                Route::post('/admin/users/{id}/giveaway', [SubscriptionController::class, 'giveaway']);

                // Subscription management
                Route::get('/admin/subscriptions', [SubscriptionController::class, 'index']);
                Route::get('/admin/users/{id}/subscriptions', [SubscriptionController::class, 'userSubscriptions']);
                Route::get('/admin/revenue', [SubscriptionController::class, 'revenue']);

                // Admin study plans (alias for frontend)
                Route::get('/admin/study-plans', [\App\Http\Controllers\Api\StudyAdminController::class, 'plans']);

                // --- ADDED MISSING ADMIN ROUTES ---
                Route::get('/admin/dashboard', [AdminController::class, 'dashboard']);
                Route::get('/admin/stats', [AdminController::class, 'getDashboardStats']);
                Route::get('/admin/detailed-analytics', [AdminController::class, 'getDetailedAnalytics']);
                Route::get('/admin/premium-users', [AdminController::class, 'getPremiumUsers']);

                // Analytics
                Route::get('/admin/analytics/users', [AnalyticsController::class, 'getUserAnalytics']);
                Route::get('/admin/analytics/exams', [AnalyticsController::class, 'getExamAnalytics']);
                Route::get('/admin/analytics/topics', [AnalyticsController::class, 'getTopicAnalytics']);
                Route::get('/admin/analytics/questions', [AnalyticsController::class, 'getQuestionAnalytics']);
                Route::get('/admin/analytics/dashboard', [AnalyticsController::class, 'getDashboard']);
                Route::get('/admin/analytics/revenue', [AnalyticsController::class, 'getRevenueAnalytics']);

                // ============================================================== 
                // GAMIFICATION - ADMIN SETTINGS
                // ==============================================================
                Route::get('/admin/points-settings', [GamificationSettingsController::class, 'index']);
                Route::get('/admin/points-settings/group', [GamificationSettingsController::class, 'getByGroup']);
                Route::post('/admin/points-settings', [GamificationSettingsController::class, 'store']);
                Route::put('/admin/points-settings', [GamificationSettingsController::class, 'update']);
                Route::delete('/admin/points-settings', [GamificationSettingsController::class, 'destroy']);
                Route::post('/admin/points-settings/adjust-points', [GamificationSettingsController::class, 'adjustUserPoints']);
                Route::post('/admin/points-settings/award-premium', [GamificationSettingsController::class, 'awardPremium']);
                Route::post('/admin/points-settings/revoke-premium', [GamificationSettingsController::class, 'revokePremium']);
                Route::get('/admin/fraud-logs', [GamificationSettingsController::class, 'getFraudLogs']);
                Route::post('/admin/fraud-logs/resolve', [GamificationSettingsController::class, 'resolveFraudLog']);

                // New Analytics API Endpoints
                Route::get('/admin/exam-categories/analytics', [AdminAnalyticsController::class, 'getCategoryAnalytics']);
                Route::get('/admin/exams/analytics', [AdminAnalyticsController::class, 'getExamAnalytics']);
                Route::get('/admin/dashboard/stats', [AdminAnalyticsController::class, 'getDashboardStats']);


                // Topic management (CRUD)

                // User management
                Route::get('/users', [UserController::class, 'index']);
                Route::get('/admin/users', [AdminController::class, 'getAllUsers']);
                Route::get('/admin/users/stats', [AdminController::class, 'userStatistics']);
                Route::post('/users', [UserController::class, 'store']);
                Route::get('/users/{id}', [UserController::class, 'show']);
                Route::put('/users/{id}', [UserController::class, 'update']);
                Route::delete('/users/{id}', [UserController::class, 'destroy']);
                Route::post('/users/{id}/activate', [UserController::class, 'activate']);
                Route::post('/users/{id}/deactivate', [UserController::class, 'deactivate']);

                // Colleges & Departments management
                Route::get('/colleges', [CollegeController::class, 'index']);
                Route::post('/colleges', [CollegeController::class, 'store']);
                Route::get('/colleges/{id}', [CollegeController::class, 'show']);
                Route::put('/colleges/{id}', [CollegeController::class, 'update']);
                Route::delete('/colleges/{id}', [CollegeController::class, 'destroy']);

                Route::get('/departments', [DepartmentController::class, 'index']);
                Route::get('/colleges/{collegeId}/departments', [DepartmentController::class, 'indexByCollege']);
                Route::post('/departments', [DepartmentController::class, 'store']);
                Route::get('/departments/{id}', [DepartmentController::class, 'show']);
                Route::put('/departments/{id}', [DepartmentController::class, 'update']);
                Route::delete('/departments/{id}', [DepartmentController::class, 'destroy']);

                // Ads Management
                Route::apiResource('ads', AdController::class);
                Route::post('/ads/{id}/toggle-active', [AdController::class, 'toggleActive']);
                Route::get('/ads/statistics', [AdController::class, 'statistics']);

                // Fix restrictive resources for index access
                Route::get('/exam-attempts', [ExamAttemptController::class, 'index']);

                // ==============================================================
                // CURRICULUM SYSTEM ΓÇö Admin CRUD
                // NOTE: All curriculum routes are registered publicly above (line ~218)
                // ==============================================================

                // ==============================================================
                // BLUEPRINT SYSTEM ΓÇö Admin CRUD
                // ==============================================================
                Route::prefix('blueprints')->group(function () {
                    Route::post('/', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'store']);
                    Route::put('/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'update']);
                    Route::delete('/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'destroy']);

                    Route::post('/themes', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'storeTheme']);
                    Route::put('/themes/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'updateTheme']);
                    Route::delete('/themes/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'destroyTheme']);

                    Route::post('/courses', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'storeCourse']);
                    Route::put('/courses/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'updateCourse']);
                    Route::delete('/courses/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'destroyCourse']);

                    Route::put('/courses/{blueprintCourseId}/item-distribution', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'upsertItemDistribution']);

                    Route::post('/outcomes', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'storeOutcome']);
                    Route::put('/outcomes/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'updateOutcome']);
                    Route::delete('/outcomes/{id}', [\App\Http\Controllers\Api\Curriculum\BlueprintController::class, 'destroyOutcome']);
                });

                // ==============================================================
                // QUESTION QUALITY
                // ==============================================================
                Route::get('/questions/quality/statistics', [\App\Http\Controllers\Api\QuestionQualityController::class, 'statistics']);
                Route::get('/questions/quality', [\App\Http\Controllers\Api\QuestionQualityController::class, 'index']);

                // ==============================================================
                // AI CONTENT READINESS ASSISTANT
                // ==============================================================
                Route::get('/content-readiness/overview', [\App\Http\Controllers\Api\ContentReadinessController::class, 'readinessOverview']);
                Route::post('/content-readiness/bulk-scan', [\App\Http\Controllers\Api\ContentReadinessController::class, 'bulkScan']);
                Route::get('/questions/{questionId}/gap', [\App\Http\Controllers\Api\ContentReadinessController::class, 'questionGap']);
                Route::post('/questions/{questionId}/improve', [\App\Http\Controllers\Api\ContentReadinessController::class, 'improveQuestion']);

                // AI Suggestions
                Route::get('/ai-suggestions/stats', [\App\Http\Controllers\Api\AISuggestionController::class, 'stats']);
                Route::post('/ai-suggestions/approve-bulk', [\App\Http\Controllers\Api\AISuggestionController::class, 'approveBulk']);
                Route::get('/ai-suggestions', [\App\Http\Controllers\Api\AISuggestionController::class, 'index']);
                Route::post('/ai-suggestions/{id}/approve', [\App\Http\Controllers\Api\AISuggestionController::class, 'approve']);
                Route::post('/ai-suggestions/{id}/reject', [\App\Http\Controllers\Api\AISuggestionController::class, 'reject']);

                // ==============================================================
                // QUESTIONS CRUD
                // ==============================================================
                Route::post('/questions', [\App\Http\Controllers\QuestionController::class, 'store']);
                Route::put('/questions/{id}', [\App\Http\Controllers\QuestionController::class, 'update']);
                Route::post('/questions/multiple', [\App\Http\Controllers\QuestionController::class, 'storeMultiple']);
                Route::put('/questions/{id}/approve', [\App\Http\Controllers\QuestionController::class, 'approve']);
                Route::put('/questions/{id}/reject', [\App\Http\Controllers\QuestionController::class, 'reject']);
                Route::post('/questions/bulk-approve', [\App\Http\Controllers\QuestionController::class, 'bulkApprove']);
                Route::post('/questions/bulk-reject', [\App\Http\Controllers\QuestionController::class, 'bulkReject']);
                Route::post('/questions/bulk-update-metadata', [\App\Http\Controllers\QuestionController::class, 'bulkUpdateMetadata']);

                // ==============================================================
                // TOPICS CRUD
                // ==============================================================
                Route::post('/topics', [\App\Http\Controllers\TopicController::class, 'store']);
                Route::put('/admin/topics/{id}', [\App\Http\Controllers\TopicController::class, 'update']);
                Route::delete('/admin/topics/{id}', [\App\Http\Controllers\TopicController::class, 'destroy']);

                // ==============================================================
                // PASSAGES CRUD
                // ==============================================================
                Route::post('/passages', [\App\Http\Controllers\PassageController::class, 'store']);
                Route::put('/passages/{id}', [\App\Http\Controllers\PassageController::class, 'update']);
                Route::delete('/passages/{id}', [\App\Http\Controllers\PassageController::class, 'destroy']);
            }
        );
    
    // SECURITY: One-time fix route only accessible when APP_DEBUG is true
    if (config('app.debug')) {
        Route::get('/fix-topics-seeder', function () {
        // Scaffold Categories
        $catMaths = \App\Models\ExamCategory::firstOrCreate(['name' => 'Mathematics'], ['description' => 'Math', 'is_active' => true]);
        $catScience = \App\Models\ExamCategory::firstOrCreate(['name' => 'Science'], ['description' => 'Scientific subjects', 'is_active' => true]);
        $catLanguage = \App\Models\ExamCategory::firstOrCreate(['name' => 'Languages'], ['description' => 'Language Studies', 'is_active' => true]);

        $topics = \App\Models\Topic::all();

        foreach ($topics as $index => $topic) {
            $category = $index % 3 == 0 ? $catMaths : ($index % 3 == 1 ? $catScience : $catLanguage);

            $exam = \App\Models\Exam::firstOrCreate(
                ['exam_title' => $topic->topic_name . ' Final Assessment'],
                [
                    'category_id' => $category->id,
                    'description' => 'Assessment for ' . $topic->topic_name,
                    'total_time' => 30,
                    'exam_type' => 'real',
                    'is_active' => true,
                ]
            );

            $questions = $topic->questions;
            if ($questions->isEmpty()) {
                for ($i = 1; $i <= 5; $i++) {
                    $q = \App\Models\Question::create([
                        'topic_id' => $topic->id,
                        'question_text' => 'Demo diff question ' . $i . ' for ' . $topic->topic_name,
                        'question_type' => 'multiple_choice',
                        'approved' => true,
                        'points' => 1,
                    ]);
                    \App\Models\ExamQuestion::create([
                        'exam_id' => $exam->id,
                        'question_id' => $q->id,
                        'points' => 1,
                        'order' => $i,
                    ]);
                }
            } else {
                foreach ($questions as $idx => $q) {
                    \App\Models\ExamQuestion::firstOrCreate([
                        'exam_id' => $exam->id,
                        'question_id' => $q->id,
                    ], [
                        'points' => 1,
                        'order' => $idx + 1,
                    ]);
                }
            }
        }

        return response()->json(['message' => 'Seeded Hierarchy Successfully!']);
    });
}

    // SaaS Routes
    Route::get('/categories/current', [ExamCategoryController::class, 'current']);

    // ============================================================== 
    // GAMIFICATION - AUTHENTICATED ROUTES
    // ==============================================================
    Route::middleware(['auth:sanctum'])->group(function () {
        // Referral
        Route::get('/user/referral', [GamificationController::class, 'getReferralInfo']);
        
        // Points
        Route::get('/user/points', [GamificationController::class, 'getPointsBalance']);
        Route::get('/user/points/history', [GamificationController::class, 'getPointsHistory']);
        
        // Activity Tracking
        Route::post('/activity/session/start', [GamificationController::class, 'startActivitySession']);
        Route::post('/activity/session/end', [GamificationController::class, 'endActivitySession']);
        Route::get('/activity/stats', [GamificationController::class, 'getActivityStats']);
        
        // Social Actions
        Route::post('/social/action', [GamificationController::class, 'trackSocialAction']);
        
        // Fraud Detection
        Route::get('/user/fraud-score', [GamificationController::class, 'getFraudScore']);
        
        // Rewards
        Route::get('/rewards/available', [RewardController::class, 'getAvailableRewards']);
        Route::get('/rewards', [RewardController::class, 'getUserRewards']);
        Route::post('/rewards/redeem', [RewardController::class, 'redeemReward']);
        Route::post('/rewards/use', [RewardController::class, 'useReward']);
        Route::get('/premium/options', [RewardController::class, 'getPremiumOptions']);
        Route::get('/premium/check-eligibility', [RewardController::class, 'checkPremiumEligibility']);
        
        // Leaderboard
        Route::get('/leaderboard', [PointsLeaderboardController::class, 'getLeaderboard']);
        Route::get('/leaderboard/user-rank', [PointsLeaderboardController::class, 'getUserRank']);
        Route::get('/leaderboard/around-user', [PointsLeaderboardController::class, 'getLeaderboardAroundUser']);
        Route::get('/leaderboard/top-referrers', [PointsLeaderboardController::class, 'getTopReferrers']);
    });
