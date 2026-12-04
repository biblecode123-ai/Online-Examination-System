# Ofijan Backend API: Full Exhaustive Documentation

This document contains a complete list of all registered API endpoints in the Ofijan Backend system.

## Global Configuration

- **Base URL**: `http://localhost:8000/api`
- **Content-Type**: `application/json`
- **Accept**: `application/json`
- **Authentication**: Bearer Token (Laravel Sanctum)

---

## 1. Public Endpoints (No Authentication)

Endpoints accessible by anyone, including unauthenticated visitors.

| Method | Endpoint | Controller Method | Description |
| :--- | :--- | :--- | :--- |
| GET | `/health` | Closure | API health and database status check. |
| GET | `/general/info` | `UserController@generalInfo` | Static system information. |
| POST | `/telegram/webhook` | `TelegramWebhookController@handleWebhook` | Incoming webhook from Telegram. |
| GET | `/telegram/set-webhook` | `TelegramWebhookController@setWebhook` | Setup route for Telegram integration. |
| GET | `/debug/tables` | Closure | Development-only table record counts. |
| POST | `/register` | `AuthController@register` | Student registration. |
| POST | `/login` | `AuthController@login` | Login and obtain token. |
| POST | `/forgot-password` | `AuthController@forgotPassword` | Reset password email request. |
| POST | `/reset-password` | `AuthController@resetPassword` | Perform password reset. |
| GET | `/auth/google` | `GoogleAuthController@redirectToGoogle` | Google OAuth redirect. |
| GET | `/auth/google/callback` | `GoogleAuthController@handleGoogleCallback` | Google OAuth callback handler. |
| GET | `/exams/public` | `PublicExamController@index` | List all public exams. |
| GET | `/exams/public/categories` | `PublicExamController@getCategories` | List categories for public exams. |
| GET | `/exams/public/category/{id}` | `PublicExamController@getByCategory` | Exams filtered by category. |
| GET | `/exams/public/{id}` | `PublicExamController@show` | View specific public exam details. |
| GET | `/exams/daily-quizzes` | `ExamController@getDailyQuizzes` | Fetch currently active daily quizzes. |
| GET | `/exams` | `ExamController@index` | List all exams (public view). |
| GET | `/exams/{id}` | `ExamController@show` | View specific exam (public view). |
| GET | `/exam-categories` | `ExamCategoryController@index` | List all exam categories. |
| GET | `/exam-categories/{id}` | `ExamCategoryController@show` | View specific category. |
| GET | `/exam-categories/{id}/exams` | `ExamCategoryController@getExams` | Exams belonging to a category. |
| GET | `/exam-categories/statistics` | `ExamCategoryController@getWithStatistics` | Categories with aggregated counts. |
| GET | `/exam-categories/distribution` | `ExamCategoryController@getCategoryDistribution` | Question distribution among categories. |
| GET | `/template-categories` | `TemplateCategoryController@index` | List PPT template categories. |
| GET | `/templates` | `TemplateController@index` | Browse premium PPT templates. |
| GET | `/tutors/marketplace` | `TutorController@getMarketplace` | Browse available tutors. |
| GET | `/posts` | `PostController@index` | List blog posts. |
| GET | `/posts/{slug}` | `PostController@show` | Read specific blog post. |
| POST | `/posts/{id}/ai/summary` | `PostController@generateSummary` | AI-generated summary of post. |
| POST | `/posts/{id}/ai/ask` | `PostController@askAI` | Ask specific questions about a post. |
| GET | `/categories` | `CategoryController@index` | General content categories. |
| GET | `/tags` | `TagController@index` | List all tags. |
| GET | `/scholarships` | `ScholarshipController@index` | Browse available scholarships. |

---

## 2. Authenticated General Endpoints

Accessible by any logged-in user regardless of role.

| Method | Endpoint | Controller Method | Description |
| :--- | :--- | :--- | :--- |
| GET | `/profile` | `AuthController@profile` | Get logged-in user profile. |
| PUT | `/profile` | `AuthController@updateProfile` | Update name, bio, or telegram. |
| POST | `/change-password` | `AuthController@changePassword` | Change user password. |
| POST | `/logout` | `AuthController@logout` | Revoke current token. |
| GET | `/notifications` | `NotificationController@index` | List user notifications. |
| PUT | `/notifications/mark-all-as-read` | `NotificationController@markAllAsRead`| Clear unread notifications. |
| POST | `/payments/initialize` | `PaymentController@initialize` | Start a new subscription payment. |
| GET | `/plans` | `PlanController@index` | View available subscription plans. |
| POST | `/ai/fix-grammar` | `PostController@fixGrammar` | AI assistant for content writing. |
| GET | `/sync/status` | `DeltaSyncController@getSyncStatus` | Mobile sync state check. |

---

## 3. Student Specialized Endpoints

Specifically for users with the `student` role.

| Method | Endpoint | Controller Method | Description |
| :--- | :--- | :--- | :--- |
| GET | `/student/dashboard` | `UserController@studentDashboard` | Personalized stats and overview. |
| GET | `/student/exam-attempts` | `ExamAttemptController@getMyAttempts` | History of taken exams. |
| GET | `/student/answers` | `StudentAnswerController@getMyAnswers` | Detailed history of answers given. |
| POST | `/student/answers/submit` | `StudentAnswerController@submitAnswer` | Submit an answer for a question. |
| GET | `/student/activities` | `StudentActivityLogController@getMyLogs` | Own activity trail. |
| GET | `/student/exam-preferences` | `StudentExamPreference@getMyPreferences`| Personalized study settings. |
| POST | `/tutors/profile` | `TutorController@createProfile` | Create student tutor profile. |
| GET | `/messages` | `TutorController@getMyMessages` | Chat interaction list. |

---

## 4. Teacher Specialized Endpoints

Specifically for users with the `teacher` role.

| Method | Endpoint | Controller Method | Description |
| :--- | :--- | :--- | :--- |
| GET | `/teacher/dashboard` | `TeacherResultsController@dashboard` | Overview of assigned students/exams. |
| GET | `/teacher/exams` | `TeacherExamController@index` | List teacher-created/assigned exams. |
| POST | `/teacher/exams/{id}/questions` | `TeacherExamController@addQuestions` | Add questions to a teacher exam. |
| POST | `/teacher/exams/{id}/assign-students`| `TeacherExamAssignment@assign` | Set students for an exam. |
| GET | `/teacher/students` | `TeacherStudentController@index` | List students managed by teacher. |
| GET | `/teacher/statistics/difficulty` | `QuestionStatistics@getDifficulty` | Stats on question toughness. |
| GET | `/teacher/exams/{id}/results` | `TeacherResults@getExamResults` | Full grade report for an exam. |

---

## 5. Content Management (Admin / Encoder / Teacher)

End-points for managing the library of questions and exams.

| Method | Endpoint | Module | Description |
| :--- | :--- | :--- | :--- |
| GET | `/content/questions` | Questions | View all questions (paginated). |
| POST | `/questions` | Questions | Create a new question. |
| PUT | `/questions/{id}/approve`| Admin | Approve a question for exams. |
| GET | `/content/exams` | Exams | View all exams. |
| POST | `/exams` | Exams | Create a new exam. |
| POST | `/exams/{id}/activate` | Exams | Go live with an exam. |
| GET | `/content/exam-categories`| Categories | Manage exam categories. |
| GET | `/questions/top-five` | Analytics | Most popular questions. |
| GET | `/questions/topic/{id}` | Questions | Bulk fetch by topic. |

---

## 6. Admin Exclusive Endpoints

High-level system administration and analytics.

| Method | Endpoint | Module | Description |
| :--- | :--- | :--- | :--- |
| GET | `/admin/dashboard` | Analytics | Master system dashboard. |
| GET | `/admin/analytics/revenue`| Finance | Monthly income reports. |
| GET | `/admin/detailed-analytics`| Analytics | Granular user behavior trends. |
| GET | `/admin/premium-users` | Users | List of paying subscribers. |
| API | `/users` | Management | Full User CRUD (GET, POST, PUT, DELETE). |
| API | `/milestones` | Staff | Management of performance targets. |
| GET | `/testimonials/pending` | Social | Moderate student feedback. |
| POST | `/leaderboards/generate` | Social | Recalculate global rankings. |
| GET | `/admin/settings` | System | Global platform configuration. |
| POST | `/admin/payments/{id}/approve`| Finance | Manually verify proof-of-payment. |

---

## 7. Data Structures (Brief)

### Question Types
- `multiple_choice`: Requires `options` array.
- `true_false`: Predetermined two options.
- `essay`: Qualitative answer.
- `matching`: Requires `matching_pairs` array.

### Roles
- `student`: Standard user, can attempt exams.
- `teacher`: Can manage groups of students and specific exams.
- `encoder`: Content creation specialist.
- `admin`: Full system control.

---

*Document Version: 1.1 - Last Updated April 17, 2026*
