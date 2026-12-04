# Student Dashboard API Endpoints Documentation

## Overview
This document lists all API endpoints necessary for developing the student dashboard, organized by feature module with descriptions and related database tables.

---

## 1. Authentication & User Profile

### Base Endpoints
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/register` | Register new student account | `users`, `user_profiles` |
| POST | `/api/login` | Authenticate and get token | `users`, `personal_access_tokens` |
| POST | `/api/forgot-password` | Request password reset | `users`, `password_resets` |
| POST | `/api/reset-password` | Reset password with token | `users` |
| POST | `/api/logout` | Logout current session | `personal_access_tokens` |
| POST | `/api/logout-all` | Logout all devices | `personal_access_tokens` |

### Google OAuth
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/auth/google` | Redirect to Google OAuth | - |
| GET | `/api/auth/google/callback` | Handle Google callback | `users` |
| GET | `/api/auth/google/link` | Link Google to existing account | `users` |
| POST | `/api/auth/google/unlink` | Unlink Google account | `users` |
| POST | `/api/auth/google/check` | Check Google link status | `users` |

### Profile Management
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/profile` | Get current user profile | `users`, `user_profiles`, `roles` |
| PUT | `/api/profile` | Update user profile | `users`, `user_profiles` |
| POST | `/api/change-password` | Change user password | `users` |
| GET | `/api/user` | Get authenticated user data | `users` |

### Telegram Integration
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/user/telegram-link-code` | Get Telegram linking code | `users` |

### CV & Job Preferences
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/user/cv-data` | Save CV data | `user_profiles` |
| GET | `/api/user/cv-data` | Get CV data | `user_profiles` |
| POST | `/api/user/job-preferences` | Save job preferences | `user_profiles`, `job_preferences` |
| GET | `/api/user/job-preferences` | Get job preferences | `user_profiles`, `job_preferences` |
| POST | `/api/user/refine-cv-content` | AI refine CV content | - |
| POST | `/api/ai/generate-application-letter` | Generate cover letter | - |

---

## 2. Student Dashboard Overview

### Main Dashboard
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/student/dashboard` | Get student dashboard data | `users`, `exam_attempts`, `leaderboards`, `subscriptions` |
| GET | `/api/student/activities/summary` | Get activity summary | `student_activity_logs` |

### Performance & Analytics
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/performance/me` | Get my performance stats | `exam_attempts`, `student_answers`, `leaderboards` |
| GET | `/api/performance/challenge` | Get challenge questions | `questions`, `exam_attempts` |
| GET | `/api/performance/topics/search` | Search topic performance | `topics`, `student_answers` |
| GET | `/api/performance/question-types` | Get question type analysis | `questions`, `student_answers` |
| GET | `/api/student/answers/performance` | Get answer performance data | `student_answers`, `questions` |

---

## 3. Exam Management

### Browse Exams
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/exams/public` | List public exams | `exams`, `exam_categories` |
| GET | `/api/exams/public/{id}` | Get exam details | `exams`, `exam_categories`, `departments` |
| GET | `/api/exams/public/{id}/questions` | Get exam questions | `exams`, `questions`, `exam_questions`, `question_options` |
| GET | `/api/exams` | List all exams (authenticated) | `exams`, `exam_categories` |
| GET | `/api/exams/{id}` | Get exam details (auth) | `exams`, `exam_categories` |
| GET | `/api/exams/{id}/questions` | Get exam with questions | `exams`, `questions`, `exam_questions` |
| GET | `/api/exams/category/{categoryId}` | Get exams by category | `exams`, `exam_categories` |

### Exam Categories
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/exam-categories` | List exam categories | `exam_categories` |
| GET | `/api/exam-categories/{id}` | Get category details | `exam_categories` |
| GET | `/api/exam-categories/{id}/exams` | Get exams in category | `exam_categories`, `exams` |
| GET | `/api/exam-categories/available-exams` | Categories with available exams | `exam_categories`, `exams` |

### Exam Attempts
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/student/exam-attempts` | Get my exam attempts | `exam_attempts`, `exams` |
| GET | `/api/exam-attempts` | List all attempts | `exam_attempts`, `exams`, `users` |
| GET | `/api/exam-attempts/{id}` | Get attempt details | `exam_attempts`, `student_answers` |
| POST | `/api/exams/public/{id}/start` | Start exam attempt | `exam_attempts`, `exams` |
| POST | `/api/exams/public/attempt/{id}/submit` | Submit exam attempt | `exam_attempts`, `student_answers` |

---

## 4. Quiz System (Premium)

### Quiz Access
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/exams/daily-quizzes` | Get daily quizzes | `exams`, `exam_categories` |
| POST | `/api/quiz/exams/{id}/start` | Start quiz attempt | `exam_attempts` |
| POST | `/api/quiz/exams/{id}/submit` | Submit quiz answers | `exam_attempts`, `student_answers` |
| GET | `/api/quiz/exams/{id}/time-remaining` | Get remaining time | `exam_attempts` |
| GET | `/api/quiz/history` | Get quiz attempt history | `exam_attempts`, `exams` |

### Quiz Leaderboard
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/quiz/leaderboard` | Get quiz leaderboard | `leaderboards`, `users` |
| GET | `/api/quiz/leaderboard/user/{userId}` | Get user quiz details | `leaderboards`, `exam_attempts` |

---

## 5. Question & Answer Management

### Student Answers
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/student/answers` | Get my answers | `student_answers`, `questions` |
| GET | `/api/student/answers/performance` | Get performance analysis | `student_answers`, `questions` |
| POST | `/api/student/answers/submit` | Submit answer | `student_answers`, `exam_attempts` |
| GET | `/api/student-answers/{id}` | Get answer details | `student_answers`, `questions` |

### Questions
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/questions/{id}/related` | Get related questions | `questions`, `topics` |
| POST | `/api/ai/explain-question` | AI explain question | - |

---

## 6. Leaderboards

### Rankings
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/leaderboard` | Get main leaderboard | `leaderboards`, `users` |
| GET | `/api/leaderboard/daily` | Daily leaderboard | `leaderboards` |
| GET | `/api/leaderboard/weekly` | Weekly leaderboard | `leaderboards` |
| GET | `/api/leaderboard/monthly` | Monthly leaderboard | `leaderboards` |
| GET | `/api/leaderboard/yearly` | Yearly leaderboard | `leaderboards` |
| GET | `/api/leaderboard/all-time` | All-time leaderboard | `leaderboards` |
| GET | `/api/leaderboard/exam/{examId}` | Exam-specific leaderboard | `leaderboards`, `exams` |
| GET | `/api/leaderboard/user/{userId}` | Get user positions | `leaderboards` |
| GET | `/api/leaderboard/top` | Get top performers | `leaderboards`, `users` |
| GET | `/api/leaderboard/quiz/category/{categoryId}` | Quiz category leaderboard | `leaderboards` |
| GET | `/api/leaderboard/quiz/slug/{slug}` | Quiz leaderboard by slug | `leaderboards` |

---

## 7. Study Materials

### Materials Access
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/study-materials` | List study materials | `study_materials` |
| GET | `/api/study-materials/{studyMaterial}` | Get material details | `study_materials` |
| GET | `/api/study-materials/{studyMaterial}/download` | Download material | `study_materials` |

---

## 8. Scholarships

### Browse Scholarships
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/scholarships` | List scholarships | `scholarships`, `scholarship_types` |
| GET | `/api/scholarships/{id}` | Get scholarship details | `scholarships`, `scholarship_images` |

### Scholarship Types
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/scholarship-types` | List scholarship types | `scholarship_types` |
| GET | `/api/scholarship-types/{id}` | Get type details | `scholarship_types` |
| GET | `/api/scholarship-types/active` | Active types only | `scholarship_types` |
| GET | `/api/scholarship-types/with-scholarships` | Types with scholarships | `scholarship_types`, `scholarships` |

### Student Preferences
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/student/scholarship-preferences` | Get my preferences | `student_scholarship_preferences` |
| GET | `/api/student/scholarship-preferences/summary` | Get preferences summary | `student_scholarship_preferences` |

---

## 10. Notifications

### Notification Management
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/notifications` | Get user notifications | `notifications` |
| GET | `/api/notifications/unread-count` | Get unread count | `notifications` |
| PUT | `/api/notifications/{id}/mark-as-read` | Mark as read | `notifications` |
| PUT | `/api/notifications/mark-all-as-read` | Mark all as read | `notifications` |
| DELETE | `/api/notifications/{id}` | Delete notification | `notifications` |

---

## 11. Subscriptions & Payments

### Subscription Management
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/plans` | List subscription plans | `plans` |
| GET | `/api/subscriptions/my` | Get my subscription | `subscriptions`, `plans` |

### Payments
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/payments/initialize` | Initialize payment | `payments` |
| POST | `/api/payments/initiate` | Initiate payment | `payments` |
| POST | `/api/payments/upload-proof` | Upload payment proof | `payments` |
| GET | `/api/payments/my` | Get my payments | `payments` |
| GET | `/api/user/payments` | List user payments | `payments` |
| POST | `/api/payments/submit-proof` | Submit payment proof | `subscription_payments` |

---

## 12. Blog & Content

### Posts
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/posts` | List blog posts | `posts`, `categories`, `tags` |
| GET | `/api/posts/{slug}` | Get post by slug | `posts`, `post_media`, `users` |
| GET | `/api/posts/featured` | Get featured posts | `posts` |
| GET | `/api/posts/{slug}/related` | Get related posts | `posts`, `tags` |

### Interactions
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/posts/{postId}/like` | Toggle like | `post_likes` |
| GET | `/api/posts/{postId}/like/check` | Check like status | `post_likes` |
| GET | `/api/posts/{postId}/likes` | Get post likes | `post_likes`, `users` |
| POST | `/api/posts/{postId}/comments` | Add comment | `post_comments` |
| GET | `/api/posts/{postId}/comments` | Get post comments | `post_comments`, `users` |
| PUT | `/api/comments/{id}` | Update comment | `post_comments` |
| DELETE | `/api/comments/{id}` | Delete comment | `post_comments` |

### AI Features
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/posts/{id}/ai/summary` | Generate AI summary | `posts` |
| POST | `/api/posts/{id}/ai/questions` | Generate study questions | `posts` |
| POST | `/api/posts/{id}/ai/ask` | Ask AI about post | `posts` |

### Media
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/posts/{postId}/media` | Get post media | `post_media` |

---

## 13. Activity Logs

### Activity Tracking
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/student/activities` | Get my activity logs | `student_activity_logs` |
| POST | `/api/activities/log` | Log new activity | `student_activity_logs` |
| GET | `/api/activities/recent` | Get recent activities | `student_activity_logs` |

---

## 14. Delta Sync (Mobile Optimization)

### Sync Endpoints
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| POST | `/api/exams/sync` | Sync exams data | `exams`, `delta_sync_tracking` |
| POST | `/api/competitions/sync` | Sync competitions | `leaderboards` |
| POST | `/api/submissions/sync` | Sync submissions | `exam_attempts`, `student_answers` |
| POST | `/api/notifications/sync` | Sync notifications | `notifications` |
| GET | `/api/sync/status` | Get sync status | `delta_sync_tracking` |

---

## 15. Templates (Premium PPT)

### Template Access
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/template-categories` | List template categories | `template_categories` |
| GET | `/api/template-categories/{id}` | Get category | `template_categories` |
| GET | `/api/templates` | List templates | `templates`, `template_categories` |
| GET | `/api/templates/{id}` | Get template | `templates` |
| GET | `/api/templates/category/{categoryId}` | Templates by category | `templates` |
| POST | `/api/templates/{id}/download` | Download template | `templates`, `template_downloads` |
| GET | `/api/templates/{id}/download-file` | Download file | `templates` |
| GET | `/api/my-template-downloads` | Get my downloads | `template_downloads` |

---

## 16. Academic Data

### Colleges & Departments
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/colleges` | List colleges | `colleges` |
| GET | `/api/colleges/{id}` | Get college | `colleges` |
| GET | `/api/departments` | List departments | `departments` |
| GET | `/api/departments/{id}` | Get department | `departments` |
| GET | `/api/colleges/{id}/departments` | College departments | `departments` |

---

## 17. Categories & Tags (Blog)

### Content Organization
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/categories` | List blog categories | `blog_categories` |
| GET | `/api/categories/{slug}` | Get category | `blog_categories` |
| GET | `/api/tags` | List tags | `tags` |
| GET | `/api/tags/{slug}` | Get tag | `tags` |

---

## 18. Topics

### Topic Management
| Method | Endpoint | Description | Database Tables |
|--------|----------|-------------|-----------------|
| GET | `/api/topics` | List topics | `topics`, `exam_categories` |
| GET | `/api/topics/{id}` | Get topic | `topics`, `questions` |
| GET | `/api/topics/grouped` | Grouped topics | `topics`, `exam_categories` |
| GET | `/api/topics/category/{categoryId}` | Topics by category | `topics` |

---

## Database Schema Summary

### Core Tables
| Table | Description | Key Fields |
|-------|-------------|------------|
| `users` | User accounts | id, name, email, password, role_id, is_premium, telegram_user_id, avatar |
| `user_profiles` | Extended user data | user_id, cv_data, job_preferences, phone_number |
| `roles` | User roles | id, name, slug |
| `permissions` | Permission definitions | id, name, slug |
| `personal_access_tokens` | API tokens | tokenable_id, tokenable_type, token, abilities |

### Exam System
| Table | Description | Key Fields |
|-------|-------------|------------|
| `exam_categories` | Exam categories | id, name, slug, description, time_limit_minutes |
| `exams` | Exam definitions | id, exam_title, category_id, total_time, is_active, is_premium |
| `exam_questions` | Exam-Question pivot | exam_id, question_id, order_number, points |
| `exam_attempts` | Student exam attempts | user_id, exam_id, score, start_time, end_time, status |
| `exam_modes` | Exam mode types | id, name, description |

### Question System
| Table | Description | Key Fields |
|-------|-------------|------------|
| `questions` | Question bank | id, question_text, question_type, topic_id, approved |
| `question_options` | MCQ options | question_id, option_text, is_correct |
| `student_answers` | Student responses | attempt_id, question_id, selected_option_id, is_correct, points |
| `topics` | Subject topics | id, topic_name, category_id |
| `passages` | Reading passages | id, passage_text, title |
| `question_groups` | Question groupings | id, exam_id, name, instruction_id |
| `instructions` | Question instructions | id, instruction_text, context_type |

### Premium & Subscriptions
| Table | Description | Key Fields |
|-------|-------------|------------|
| `plans` | Subscription plans | id, name, price, duration_days, feature_limits, is_active |
| `subscriptions` | User subscriptions | user_id, plan_id, start_date, end_date, status |
| `subscription_payments` | Payment records | subscription_id, amount, payment_method, status |
| `payments` | General payments | user_id, amount, payment_type, status, transaction_id |
| `payment_settings` | Payment configuration | provider, settings |

### Leaderboards
| Table | Description | Key Fields |
|-------|-------------|------------|
| `leaderboards` | Ranking data | user_id, exam_id, score, points, rank, category_id, period |

### Notifications
| Table | Description | Key Fields |
|-------|-------------|------------|
| `notifications` | User notifications | user_id, title, message, type, is_read, data |
| `telegram_scholarship_notifications` | Telegram notifications | scholarship_id, telegram_message_id, status |

### Blog System
| Table | Description | Key Fields |
|-------|-------------|------------|
| `posts` | Blog posts | id, title, slug, content, author_id, status, featured |
| `blog_categories` | Post categories | id, name, slug |
| `post_categories` | Post-Category pivot | post_id, category_id |
| `tags` | Content tags | id, name, slug |
| `post_tags` | Post-Tag pivot | post_id, tag_id |
| `post_likes` | Post likes | post_id, user_id |
| `post_comments` | Post comments | post_id, user_id, content |
| `post_media` | Post media files | post_id, file_path, media_type |

### Scholarships
| Table | Description | Key Fields |
|-------|-------------|------------|
| `scholarships` | Scholarship listings | id, title, description, deadline, is_active, requirements |
| `scholarship_types` | Scholarship categories | id, name, description, is_active |
| `scholarship_images` | Scholarship images | scholarship_id, image_path |
| `student_scholarship_preferences` | Student preferences | user_id, scholarship_type_id, preferred_locations |

### Study Materials
| Table | Description | Key Fields |
|-------|-------------|------------|
| `study_materials` | Learning resources | id, title, description, file_path, material_type, is_active |

### Templates
| Table | Description | Key Fields |
|-------|-------------|------------|
| `template_categories` | Template groups | id, name, description |
| `templates` | PPT templates | id, title, category_id, file_path, thumbnail, download_count, is_premium |
| `template_downloads` | Download history | user_id, template_id, downloaded_at |

### Activity & Logs
| Table | Description | Key Fields |
|-------|-------------|------------|
| `student_activity_logs` | Activity tracking | student_id, activity_type, description, ip_address, user_agent |
| `delta_sync_tracking` | Mobile sync status | user_id, entity_type, last_sync_at, sync_status |
| `milestones` | Achievement tracking | user_id, milestone_type, title, achieved_at |
| `user_exams` | User-exam assignments | user_id, exam_id, assigned_by |

### Academic Data
| Table | Description | Key Fields |
|-------|-------------|------------|
| `colleges` | Educational institutions | id, name, code, location, is_active |
| `departments` | Academic departments | id, college_id, name, code, description |
| `student_exam_preferences` | Student preferences | user_id, category_id, department_id, preferred_topics |

### Statistics
| Table | Description | Key Fields |
|-------|-------------|------------|
| `question_statistics` | Question analytics | question_id, exam_id, total_attempts, correct_count, unique_users_count |
| `option_statistics` | Option analytics | question_id, option_id, selection_count |
| `system_analytics` | System metrics | metric_type, metric_value, recorded_at |
| `user_daily_analytics` | Daily user stats | user_id, date, exams_completed, questions_answered, time_spent |

---

## Authentication Requirements

### Public Endpoints (No Auth)
- `/api/health`
- `/api/register`, `/api/login`, `/api/forgot-password`
- `/api/auth/google/*`
- `/api/exams/public/*`, `/api/exam-categories`
- `/api/scholarships`, `/api/scholarship-types`
- `/api/posts`, `/api/posts/{slug}`
- `/api/categories`, `/api/tags`
- `/api/study-materials`
- `/api/templates`, `/api/template-categories`
- `/api/plans`

### Authenticated Endpoints (Sanctum Token)
Most endpoints require `Authorization: Bearer {token}` header

### Role-Based Endpoints
- **Student Only**: `/api/student/*`
- **Teacher Only**: `/api/teacher/*`
- **Admin/Encoder**: `/api/admin/*`, `/api/encoder/*`
- **Premium Required**: `/api/quiz/*`, `/api/templates/{id}/download`

---

## Response Format

### Success Response
```json
{
  "success": true,
  "data": { ... },
  "message": "Operation successful"
}
```

### Error Response
```json
{
  "success": false,
  "message": "Error description",
  "errors": { ... }
}
```

### Paginated Response
```json
{
  "success": true,
  "data": { ... },
  "meta": {
    "current_page": 1,
    "last_page": 10,
    "per_page": 20,
    "total": 200
  }
}
```
