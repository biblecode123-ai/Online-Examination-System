# Ofijan CMS — API V1 Documentation

> **Base URL:** `{host}/api/v1`
> **Content-Type:** `application/json`
> **Auth:** Bearer Token (Laravel Sanctum)
> **Last Updated:** July 2026

---

## Table of Contents

1. [Authentication](#1-authentication)
2. [Response Format](#2-response-format)
3. [Error Handling](#3-error-handling)
4. [Pagination](#4-pagination)
5. [Endpoints](#5-endpoints)
   - [Auth](#auth)
   - [User Profile](#user-profile)
   - [Colleges](#colleges)
   - [Departments](#departments)
   - [Topics](#topics)
   - [Exam Categories](#exam-categories)
   - [Exams](#exams)
   - [Questions](#questions)
   - [Question Options](#question-options)
   - [Question Groups](#question-groups)
   - [Passages](#passages)
   - [Instructions](#instructions)
   - [Student](#student)
   - [Subscriptions](#subscriptions)
   - [Payments](#payments)
   - [Plans](#plans)
   - [Dashboard (Admin/Encoder)](#dashboard-adminencoder)
   - [Settings](#settings)
   - [Media & Templates](#media--templates)
   - [Leaderboard](#leaderboard)
   - [AI](#ai)
   - [Delta Sync](#delta-sync)
   - [Telegram](#telegram)
   - [Ads](#ads)
   - [Notifications](#notifications)
   - [Milestones](#milestones)
6. [Resource Shapes](#6-resource-shapes)

---

## 1. Authentication

### Token-Based Auth (Sanctum)

All protected endpoints require a `Bearer` token in the `Authorization` header:

```
Authorization: Bearer {your_token_here}
```

### Roles

| Role | Access Level |
|------|-------------|
| `student` | Exam taking, performance tracking, testimonials |
| `teacher` | Question/exam creation, statistics |
| `encoder` | Content creation (questions, exams) |
| `admin` | Full access — dashboard, payments, subscriptions, settings |

---

## 2. Response Format

### Success Response

```json
{
  "success": true,
  "message": "Success",
  "data": { ... },
  "meta": { "version": "v1" }
}
```

### Created Response (201)

```json
{
  "success": true,
  "message": "Resource created successfully",
  "data": { ... },
  "meta": { "version": "v1" }
}
```

### No Content Response (200)

```json
{
  "success": true,
  "message": "Resource deleted successfully",
  "meta": { "version": "v1" }
}
```

### Error Response

```json
{
  "success": false,
  "message": "Error description",
  "errors": { ... },
  "meta": { "version": "v1" }
}
```

---

## 3. Error Handling

| HTTP Code | Meaning | When |
|-----------|---------|------|
| `400` | Bad Request | Malformed request |
| `401` | Unauthenticated | Missing or invalid token |
| `403` | Forbidden | Insufficient permissions |
| `404` | Not Found | Resource doesn't exist |
| `422` | Validation Failed | Invalid input — `errors` field contains field-specific messages |
| `429` | Too Many Requests | Rate limit exceeded |
| `500` | Server Error | Internal failure |

### Validation Error Example (422)

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "email": ["The email field is required."],
    "password": ["The password must be at least 8 characters."]
  },
  "meta": { "version": "v1" }
}
```

---

## 4. Pagination

Paginated endpoints return results in `data` with pagination info in `meta`:

```json
{
  "success": true,
  "message": "Success",
  "data": [ ... ],
  "meta": {
    "version": "v1",
    "pagination": {
      "current_page": 1,
      "per_page": 10,
      "total": 55,
      "total_pages": 6
    }
  }
}
```

**Query Parameters:**

| Param | Default | Description |
|-------|---------|-------------|
| `page` | `1` | Page number |
| `per_page` | `10` | Items per page (max 100) |

---

## 5. Endpoints

> **Legend:** 🔒 = Auth required | 👑 = Admin | 📝 = Admin/Encoder/Teacher | 🎓 = Student

---

### Auth

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/register` | — | Register new account |
| `POST` | `/login` | — | Login, returns token |
| `POST` | `/forgot-password` | — | Request password reset |
| `POST` | `/reset-password` | — | Reset password |
| `GET` | `/auth/google` | — | Google OAuth redirect |
| `GET` | `/auth/google/callback` | — | Google OAuth callback |
| `POST` | `/auth/google/mobile` | — | Google OAuth for mobile |
| `GET` | `/profile` | 🔒 | Get current user profile |
| `GET` | `/auth/me` | 🔒 | Same as profile |
| `PUT` | `/profile` | 🔒 | Update profile |
| `POST` | `/change-password` | 🔒 | Change password |
| `POST` | `/logout` | 🔒 | Logout (revoke token) |
| `POST` | `/logout-all` | 🔒 | Revoke all tokens |
| `GET` | `/auth/google/link` | 🔒 | Link Google account |
| `GET` | `/auth/google/link/callback` | 🔒 | Link callback |
| `POST` | `/auth/google/unlink` | 🔒 | Unlink Google account |
| `POST` | `/auth/google/check` | 🔒 | Check Google link status |

#### POST `/register`

**Request:**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "password123",
  "role": "student"
}
```

**Response (201):**
```json
{
  "success": true,
  "message": "User registered successfully",
  "data": {
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com", "role": "student", ... },
    "token": "1|abc123...",
    "token_type": "Bearer"
  }
}
```

#### POST `/login`

**Request:**
```json
{
  "email": "john@example.com",
  "password": "password123"
}
```

**Response (200):**
```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "user": { "id": 1, "name": "John Doe", "email": "john@example.com", "role": "student", ... },
    "token": "2|def456...",
    "token_type": "Bearer"
  }
}
```

---

### User Profile

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/user` | 🔒 | Get current user |
| `POST` | `/user/cv-data` | 🔒 | Save CV data |
| `GET` | `/user/cv-data` | 🔒 | Get CV data |
| `POST` | `/user/job-preferences` | 🔒 | Save job preferences |
| `GET` | `/user/job-preferences` | 🔒 | Get job preferences |
| `POST` | `/user/refine-cv-content` | 🔒 | AI refine CV |
| `GET` | `/user/telegram-link-code` | 🔒 | Get Telegram link code |
| `GET` | `/users` | 👑 | List all users |
| `POST` | `/users` | 👑 | Create user |
| `GET` | `/users/{id}` | 👑 | Get user by ID |
| `PUT` | `/users/{id}` | 👑 | Update user |
| `DELETE` | `/users/{id}` | 👑 | Delete user |
| `POST` | `/users/{id}/activate` | 👑 | Activate user |
| `POST` | `/users/{id}/deactivate` | 👑 | Deactivate user |

---

### Colleges

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/colleges` | — | List colleges |
| `GET` | `/colleges/{id}` | — | Get college |
| `GET` | `/colleges/list-all` | 📝 | List all (flat) |
| `POST` | `/colleges` | 👑 | Create college |
| `PUT` | `/colleges/{id}` | 👑 | Update college |
| `DELETE` | `/colleges/{id}` | 👑 | Delete college |

---

### Departments

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/departments` | — | List departments |
| `GET` | `/departments/{id}` | — | Get department |
| `GET` | `/colleges/{id}/departments` | — | Departments by college |
| `GET` | `/departments/list-all` | 📝 | List all (flat) |
| `POST` | `/departments` | 👑 | Create department |
| `PUT` | `/departments/{id}` | 👑 | Update department |
| `DELETE` | `/departments/{id}` | 👑 | Delete department |

---

### Topics

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/topics` | — | List topics |
| `GET` | `/topics/{id}` | — | Get topic |
| `GET` | `/topics/grouped` | — | Topics grouped |
| `GET` | `/topics/search` | — | Search topics |
| `GET` | `/topics/active` | — | Active topics |
| `GET` | `/topics/dashboard` | — | Topic dashboard |
| `GET` | `/topics/statistics` | — | Topic statistics |
| `GET` | `/topics/category/{categoryId}` | — | Topics by category |
| `GET` | `/topics/difficulty/{difficulty}` | — | By difficulty level |
| `GET` | `/topics/has-questions` | — | Topics with questions |
| `GET` | `/topics/with-many-questions` | 📝 | Popular topics |
| `GET` | `/topics/{id}/questions` | 📝 | Topic + questions |
| `POST` | `/topics` | 📝 | Create topic |
| `PUT` | `/admin/topics/{id}` | 📝 | Update topic |
| `DELETE` | `/admin/topics/{id}` | 📝 | Delete topic |

---

### Exam Categories

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/exam-categories` | — | List categories |
| `GET` | `/exam-categories/popular` | — | Popular categories |
| `GET` | `/exam-categories/statistics` | — | Stats with counts |
| `GET` | `/exam-categories/distribution` | — | Category distribution |
| `GET` | `/exam-categories/{id}` | 🔒 | Get category (auth) |
| `GET` | `/exam-categories/{id}/exams` | 🔒 | Category exams (auth) |
| `GET` | `/exam-categories/{id}/statistics` | 🔒 | Performance stats |
| `GET` | `/categories/current` | — | Current category |
| `GET` | `/exam-categories/search` | 🔒 | Search categories |
| `GET` | `/exam-categories/name/{name}` | 🔒 | Get by name |
| `GET` | `/exam-categories/topics-questions` | 🔒 | With topics & questions |
| `GET` | `/exam-categories/exams-questions` | 🔒 | With exams & questions |
| `GET` | `/exam-categories/available-exams` | 🔒 | With available exams |
| `GET` | `/exam-categories/dashboard` | 🔒 | Dashboard overview |
| `POST` | `/exam-categories` | 📝 | Create category |
| `PUT` | `/exam-categories/{id}` | 📝 | Update category |
| `DELETE` | `/exam-categories/{id}` | 📝 | Delete category |
| `PUT` | `/exam-categories/{id}/activate` | 📝 | Activate |
| `PUT` | `/exam-categories/{id}/deactivate` | 📝 | Deactivate |

---

### Exams

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/exams/public` | — | Public exams list |
| `GET` | `/exams/public/categories` | — | Public categories |
| `GET` | `/exams/public/category/{categoryId}` | — | Public by category |
| `GET` | `/exams/public/{id}` | — | Public exam detail |
| `GET` | `/exams/public/{id}/questions` | — | Public exam questions |
| `GET` | `/exams/daily-quizzes` | — | Daily quizzes |
| `GET` | `/exams` | — | List exams |
| `GET` | `/exams/{id}` | — | Get exam |
| `GET` | `/exams/{id}/questions` | — | Exam with questions |
| `GET` | `/exams/available` | — | Available exams |
| `GET` | `/exams/dashboard` | — | Exam dashboard |
| `GET` | `/exams/statistics` | — | Exam statistics |
| `GET` | `/exams/search` | — | Search exams |
| `GET` | `/exams/category/{categoryId}` | — | Exams by category |
| `GET` | `/exams/type/{type}` | — | Exams by type |
| `GET` | `/exams/creator/{userId}` | — | Exams by creator |
| `GET` | `/exams/{id}/statistics` | — | Exam performance stats |
| `GET` | `/exams/{id}/question-analytics` | — | Question analytics |
| `POST` | `/exams/public/{id}/start` | 🔒 | Start attempt |
| `POST` | `/exams/public/attempt/{id}/submit` | 🔒 | Submit attempt |
| `POST` | `/exams` | 📝 | Create exam |
| `PUT` | `/exams/{id}` | 📝 | Update exam |
| `PATCH` | `/exams/{id}/settings` | 📝 | Update settings |
| `DELETE` | `/exams/{id}` | 📝 | Delete exam |
| `POST` | `/exams/{id}/activate` | 📝 | Activate |
| `POST` | `/exams/{id}/deactivate` | 📝 | Deactivate |
| `POST` | `/exams/{id}/toggle-status` | 📝 | Toggle status |
| `POST` | `/exams/{id}/send-telegram` | 📝 | Send via Telegram |
| `POST` | `/exams/from-topic` | 📝 | Create from topic |
| `POST` | `/exams/from-questions` | 📝 | Create from questions |

#### Quiz System

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/quiz/exams/{id}/start` | 🔒⭐ | Start quiz |
| `POST` | `/quiz/exams/{id}/submit` | 🔒⭐ | Submit quiz |
| `GET` | `/quiz/exams/{id}/time-remaining` | 🔒⭐ | Time remaining |
| `GET` | `/quiz/history` | 🔒⭐ | Quiz history |
| `GET` | `/quiz/leaderboard` | 🔒⭐ | Quiz leaderboard |
| `GET` | `/quiz/leaderboard/user/{userId}` | 🔒⭐ | User quiz rank |

> ⭐ = Premium subscription required

#### Quiz Analytics (Admin)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/quiz/analytics/today` | 👑 | Today's analytics |
| `GET` | `/quiz/analytics/dashboard` | 👑 | Dashboard analytics |
| `GET` | `/quiz/analytics/7days` | 👑 | Last 7 days |
| `GET` | `/quiz/analytics/30days` | 👑 | Last 30 days |
| `GET` | `/quiz/analytics/range/{start}/{end}` | 👑 | Custom range |

#### Exam Attempts (Student)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/student/exams/{examId}/start` | 🎓 | Start exam attempt |
| `POST` | `/student/exams/attempts/{attemptId}/answer` | 🎓 | Submit answer |
| `POST` | `/student/exams/attempts/{attemptId}/complete` | 🎓 | Complete exam |
| `POST` | `/student/exams/attempts/{attemptId}/submit` | 🎓 | Submit exam |
| `GET` | `/student/exam-attempts` | 🎓 | My attempts |

#### Exam Attempts (Multi-Role)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/exam-attempts` | 👑🎓👨‍🏫 | List attempts |
| `GET` | `/exam-attempts/{id}` | 👑🎓👨‍🏫 | Get attempt |
| `GET` | `/exam-attempts/exam/{examId}` | 👑🎓👨‍🏫 | Attempts by exam |
| `GET` | `/exam-attempts/by-day-of-week` | 👑🎓👨‍🏫 | Attempts by day |

---

### Questions

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/questions` | — | List questions |
| `GET` | `/questions/{id}` | — | Get question |
| `GET` | `/questions/{id}/related` | — | Related questions |
| `GET` | `/questions/top-five` | — | Top 5 questions |
| `GET` | `/questions/topic/{topicId}` | — | By topic |
| `GET` | `/questions/type/{type}` | — | By type |
| `GET` | `/questions/approved` | — | Approved only |
| `GET` | `/questions/search` | — | Search questions |
| `GET` | `/questions/random` | — | Random questions |
| `GET` | `/questions/pending` | — | Pending approval |
| `GET` | `/questions/with-options` | — | With options |
| `GET` | `/questions/without-options` | — | Without options |
| `GET` | `/questions/statistics` | — | Statistics |
| `GET` | `/questions/exam-prep` | — | For exam prep |
| `GET` | `/questions/topic-analytics` | — | Topic analytics |
| `GET` | `/questions/creator/{creatorId}` | — | By creator |
| `POST` | `/questions/{id}/submit-answer` | — | Submit answer |
| `POST` | `/questions` | 📝 | Create question |
| `POST` | `/questions/multiple` | 📝 | Create multiple |
| `PUT` | `/questions/{id}` | 📝 | Update question |
| `DELETE` | `/questions/{id}` | 📝 | Delete question |
| `PUT` | `/questions/{id}/approve` | 📝 | Approve |
| `PUT` | `/questions/{id}/reject` | 📝 | Reject |
| `POST` | `/questions/{id}/improve` | 📝 | AI improve |
| `POST` | `/questions/bulk-approve` | 📝 | Bulk approve |
| `POST` | `/questions/bulk-reject` | 📝 | Bulk reject |

---

### Question Options

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/question-options/{id}` | — | Get option |
| `GET` | `/question-options/question/{questionId}` | — | Options by question |
| `GET` | `/question-options/correct/{questionId}` | — | Correct options |
| `GET` | `/question-options/incorrect/{questionId}` | — | Incorrect options |
| `GET` | `/question-options/exam/{questionId}` | — | For exam |
| `GET` | `/question-options/search` | — | Search options |
| `GET` | `/question-options/statistics` | — | Statistics |
| `GET` | `/question-options/validate/{questionId}` | — | Validate options |
| `POST` | `/question-options` | 📝 | Create option |
| `PUT` | `/question-options/{id}` | 📝 | Update option |
| `DELETE` | `/question-options/{id}` | 📝 | Delete option |

---

### Question Groups

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/question-groups` | 📝 | List groups |
| `GET` | `/question-groups/{id}` | 📝 | Get group |
| `POST` | `/question-groups` | 📝 | Create group |
| `PUT` | `/question-groups/{id}` | 📝 | Update group |
| `DELETE` | `/question-groups/{id}` | 📝 | Delete group |

---

### Passages

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/passages/list-all` | 📝 | List all |
| `GET` | `/passages` | 📝 | List passages |
| `GET` | `/passages/{id}` | 📝 | Get passage |
| `GET` | `/passages/{id}/questions` | 📝 | Passage questions |
| `POST` | `/passages` | 📝 | Create passage |
| `PUT` | `/passages/{id}` | 📝 | Update passage |
| `DELETE` | `/passages/{id}` | 📝 | Delete passage |

---

### Instructions

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/instructions` | 📝 | List instructions |
| `GET` | `/instructions/{id}` | 📝 | Get instruction |
| `POST` | `/instructions` | 📝 | Create instruction |
| `PUT` | `/instructions/{id}` | 📝 | Update instruction |
| `DELETE` | `/instructions/{id}` | 📝 | Delete instruction |

---

### Student

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/student/dashboard` | 🎓 | Student dashboard |
| `GET` | `/student/exam-preferences` | 🎓 | Exam preferences |
| `GET` | `/student/exam-preferences/summary` | 🎓 | Preferences summary |
| `GET` | `/student/performance` | 🎓 | My performance |
| `GET` | `/student/topic-performance` | 🎓 | Topic performance |
| `GET` | `/student/question-type-analysis` | 🎓 | Question type analysis |
| `POST` | `/student/testimonials` | 🎓 | Submit testimonial |
| `GET` | `/student/activities` | 🎓 | My activities |
| `GET` | `/student/activities/summary` | 🎓 | Activity summary |
| `GET` | `/performance/me` | 👑🎓👨‍🏫 | My performance |
| `GET` | `/performance/student/{studentId}` | 👑🎓👨‍🏫 | Student performance |
| `GET` | `/performance/challenge` | 👑🎓👨‍🏫 | Challenge questions |
| `GET` | `/performance/topics/search` | 👑🎓👨‍🏫 | Topic search |
| `GET` | `/performance/question-types` | 👑🎓👨‍🏫 | Question type analysis |
| `GET` | `/testimonials` | — | List testimonials |
| `GET` | `/testimonials/published` | — | Published testimonials |
| `GET` | `/testimonials/featured` | — | Featured testimonials |

#### Student Feedback & Answers

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/student/questions/feedback` | 🎓 | Submit feedback |
| `GET` | `/student/questions/feedback` | 🎓 | My feedback |
| `GET` | `/student/answers` | 🎓 | My answers |
| `GET` | `/student/answers/performance` | 🎓 | Answer performance |
| `POST` | `/student/answers/submit` | 🎓 | Submit answer |
| `GET` | `/student-answers/{id}` | 🔒 | Get answer |

#### Question Statistics (Teacher)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/teacher/questions/{questionId}/statistics` | 👨‍🏫 | Question stats |
| `GET` | `/teacher/exams/{examId}/question-statistics` | 👨‍🏫 | Exam question stats |
| `GET` | `/teacher/statistics/difficulty-overview` | 👨‍🏫 | Difficulty overview |
| `GET` | `/teacher/exams/{examId}/questions/{questionId}/student-answers` | 👨‍🏫 | Student answers |

---

### Subscriptions

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/subscriptions/my` | 🔒 | My subscription |
| `GET` | `/admin/subscriptions` | 👑 | All subscriptions |
| `GET` | `/admin/users/{id}/subscriptions` | 👑 | User subscriptions |
| `GET` | `/admin/revenue` | 👑 | Revenue report |
| `POST` | `/admin/users/{id}/make-premium` | 👑 | Grant premium |
| `POST` | `/admin/users/{id}/remove-premium` | 👑 | Revoke premium |
| `POST` | `/admin/users/{id}/giveaway` | 👑 | Giveaway premium |

---

### Payments

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/payment-accounts` | — | Payment accounts |
| `GET` | `/payment-accounts/{id}` | — | Get account |
| `POST` | `/payments/initialize` | 🔒 | Initialize payment |
| `POST` | `/payments/initiate` | 🔒 | Initiate payment |
| `POST` | `/payments/upload-proof` | 🔒 | Upload proof |
| `POST` | `/payments/submit-proof` | 🔒 | Submit payment proof |
| `GET` | `/payments/my` | 🔒 | My payments |
| `GET` | `/user/payments` | 🔒 | User payments |
| `GET` | `/admin/payments` | 👑 | All payments |
| `GET` | `/admin/payments/pending` | 👑 | Pending payments |
| `POST` | `/admin/payments/{id}/approve` | 👑 | Approve payment |
| `POST` | `/admin/payments/{id}/reject` | 👑 | Reject payment |
| `GET` | `/admin/payment-accounts` | 👑 | Admin payment accounts |
| `POST` | `/admin/payment-accounts` | 👑 | Create account |
| `PUT` | `/admin/payment-accounts/{id}` | 👑 | Update account |
| `DELETE` | `/admin/payment-accounts/{id}` | 👑 | Delete account |

---

### Plans

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/plans` | — | List plans |
| `GET` | `/admin/subscription-plans` | 👑 | Admin list plans |
| `POST` | `/admin/subscription-plans` | 👑 | Create plan |
| `PUT` | `/admin/subscription-plans/{id}` | 👑 | Update plan |
| `DELETE` | `/admin/subscription-plans/{id}` | 👑 | Delete plan |

---

### Dashboard (Admin/Encoder)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/admin/dashboard` | 👑 | Admin dashboard |
| `GET` | `/admin/stats` | 👑 | Dashboard stats |
| `GET` | `/admin/detailed-analytics` | 👑 | Detailed analytics |
| `GET` | `/admin/premium-users` | 👑 | Premium users list |
| `GET` | `/admin/users` | 👑 | All users list |
| `GET` | `/admin/users/stats` | 👑 | User statistics |
| `GET` | `/encoder/dashboard` | 📝 | Encoder dashboard |
| `GET` | `/admin/analytics/users` | 👑 | User analytics |
| `GET` | `/admin/analytics/exams` | 👑 | Exam analytics |
| `GET` | `/admin/analytics/topics` | 👑 | Topic analytics |
| `GET` | `/admin/analytics/questions` | 👑 | Question analytics |
| `GET` | `/admin/analytics/dashboard` | 👑 | Analytics dashboard |
| `GET` | `/admin/analytics/revenue` | 👑 | Revenue analytics |
| `GET` | `/admin/exam-categories/analytics` | 👑 | Category analytics |
| `GET` | `/admin/exams/analytics` | 👑 | Exam analytics |
| `GET` | `/admin/dashboard/stats` | 👑 | Dashboard stats |
| `GET` | `/reports/performance` | 👑 | Performance report |

#### Admin Dashboard Response

```json
{
  "success": true,
  "message": "Success",
  "data": {
    "total_users": 150,
    "total_students": 120,
    "total_admins": 5,
    "total_encoders": 15,
    "total_teachers": 10,
    "total_questions": 500,
    "total_exams": 50,
    "active_exams": 40,
    "total_categories": 8,
    "active_students": 100,
    "pending_questions": 20,
    "total_exam_attempts": 2000,
    "completed_attempts": 1800,
    "total_revenue": 5000.00,
    "active_subscriptions": 80,
    "recent_activity": [ ... ]
  }
}
```

---

### Settings

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/admin/settings` | 👑 | Get settings |
| `PUT` | `/admin/settings` | 👑 | Update settings |

---

### Media & Templates

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/study-materials` | — | List materials |
| `GET` | `/study-materials/{id}` | — | Get material |
| `GET` | `/study-materials/{id}/download` | 🔒 | Download material |
| `POST` | `/study-materials` | 📝 | Upload material |
| `PUT` | `/study-materials/{id}` | 📝 | Update material |
| `DELETE` | `/study-materials/{id}` | 📝 | Delete material |
| `GET` | `/template-categories` | — | List template categories |
| `GET` | `/template-categories/{id}` | — | Get template category |
| `GET` | `/templates` | — | List templates |
| `GET` | `/templates/{id}` | — | Get template |
| `GET` | `/templates/category/{categoryId}` | — | Templates by category |
| `POST` | `/templates/{id}/download` | 🔒 | Record download |
| `GET` | `/templates/{id}/download-file` | 🔒 | Download file |
| `GET` | `/my-template-downloads` | 🔒 | My downloads |

---

### Leaderboard

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/leaderboard` | 🔒 | Main leaderboard |
| `GET` | `/leaderboard/daily` | 🔒 | Daily leaderboard |
| `GET` | `/leaderboard/weekly` | 🔒 | Weekly leaderboard |
| `GET` | `/leaderboard/monthly` | 🔒 | Monthly leaderboard |
| `GET` | `/leaderboard/yearly` | 🔒 | Yearly leaderboard |
| `GET` | `/leaderboard/all-time` | 🔒 | All-time leaderboard |
| `GET` | `/leaderboard/lifetime` | 🔒 | Lifetime (alias) |
| `GET` | `/leaderboard/exam/{examId}` | 🔒 | Exam leaderboard |
| `GET` | `/leaderboard/user/{userId}` | 🔒 | User positions |
| `GET` | `/leaderboard/top` | 🔒 | Top performers |
| `GET` | `/leaderboard/{id}` | 🔒 | Leaderboard entry |
| `GET` | `/leaderboard/quiz/category/{categoryId}` | 🔒 | Quiz category board |
| `GET` | `/leaderboard/quiz/slug/{slug}` | 🔒 | Quiz by slug |
| `GET` | `/leaderboard/quiz/category/{categoryId}/user/{userId}` | 🔒 | User quiz rank |

---


### AI

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/ai/explain-question` | 🔒 | AI explain a question |
| `POST` | `/ai/generate-application-letter` | 🔒 | AI generate application letter |

#### POST `/ai/explain-question`

**Request:**
```json
{
  "question_id": 1,
  "question_text": "What is the capital of France?",
  "options": ["London", "Paris", "Berlin", "Madrid"]
}
```

---

### Delta Sync

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/exams/sync` | 🔒 | Sync exams |
| `POST` | `/competitions/sync` | 🔒 | Sync competitions |
| `POST` | `/submissions/sync` | 🔒 | Sync submissions |
| `GET` | `/sync/status` | 🔒 | Sync status |

#### POST `/exams/sync`

**Request:**
```json
{
  "last_sync": "2026-07-01T00:00:00Z",
  "limit": 1000
}
```

**Response:**
```json
{
  "success": true,
  "data": {
    "created": [ ... ],
    "updated": [ ... ],
    "deleted": [ ... ],
    "last_sync": "2026-07-14T12:00:00+00:00"
  }
}
```

---

### Telegram

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `POST` | `/telegram/webhook` | — | Telegram webhook |
| `GET` | `/telegram/set-webhook` | — | Set webhook |

---

### Ads

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/ads/active/{placement}` | — | Active ads by placement |
| `GET` | `/ads` | 👑 | List all ads |
| `GET` | `/ads/{id}` | 👑 | Get ad |
| `POST` | `/ads` | 👑 | Create ad |
| `PUT` | `/ads/{id}` | 👑 | Update ad |
| `DELETE` | `/ads/{id}` | 👑 | Delete ad |
| `POST` | `/ads/{id}/toggle-active` | 👑 | Toggle active |
| `GET` | `/ads/statistics` | 👑 | Ad statistics |

---

### Notifications

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/notifications` | 🔒 | List notifications |
| `GET` | `/notifications/unread-count` | 🔒 | Unread count |
| `PUT` | `/notifications/{id}/mark-as-read` | 🔒 | Mark read |
| `PUT` | `/notifications/mark-all-as-read` | 🔒 | Mark all read |
| `DELETE` | `/notifications/{id}` | 🔒 | Delete notification |

---

### Milestones

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/milestones` | 🔒 | List milestones |

---

### Common (Public)

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/homepage` | — | Homepage bundle |
| `GET` | `/platform-stats` | — | Platform statistics |
| `GET` | `/dept-list` | — | Department list (simple) |
| `GET` | `/departments/public` | — | Departments (with counts) |
| `GET` | `/general/info` | — | General info |

#### GET `/homepage`

**Response:**
```json
{
  "success": true,
  "data": {
    "stats": { "total_users": 150, "total_exams": 50, "total_questions": 500, ... },
    "categories": [ ... ],
    "exams": [ ... ],
    "testimonials": [ ... ],
    "departments": [ ... ]
  }
}
```

---

### User Activity Logs

| Method | Endpoint | Auth | Description |
|--------|----------|------|-------------|
| `GET` | `/user-activity-logs` | 🔒 | List logs |
| `POST` | `/user-activity-logs` | 🔒 | Create log |
| `GET` | `/user-activity-logs/recent` | 🔒 | Recent logs |
| `GET` | `/user-activity-logs/{id}` | 🔒 | Get log |
| `PUT` | `/user-activity-logs/{id}` | 🔒 | Update log |
| `DELETE` | `/user-activity-logs/{id}` | 🔒 | Delete log |
| `GET` | `/activities/recent` | 🔒 | Recent activities |
| `GET` | `/activities/student/{studentId}` | 🔒 | Student activities |
| `GET` | `/activities/type/{type}` | 🔒 | Activities by type |

---

## 6. Resource Shapes

### User

```json
{
  "id": 1,
  "name": "John Doe",
  "email": "john@example.com",
  "role": "student",
  "is_active": true,
  "is_premium": false,
  "premium_expires_at": null,
  "telegram_username": "johndoe",
  "telegram_chat_id": null,
  "created_at": "2026-01-15T10:30:00Z",
  "updated_at": "2026-07-14T08:00:00Z",
  "questions": [],
  "exams": [],
  "exam_attempts": []
}
```

### Exam

```json
{
  "id": 1,
  "exam_title": "Biology Midterm",
  "has_password": false,
  "is_active": true,
  "total_time": 60,
  "category_id": 1,
  "created_by": 1,
  "created_at": "2026-01-15T10:30:00Z",
  "updated_at": "2026-07-14T08:00:00Z",
  "questions_count": 20,
  "is_time_limited_quiz": true,
  "effective_time_limit": 60,
  "has_countdown": true,
  "remaining_time_seconds": 3540,
  "is_time_expired": false,
  "category": { "id": 1, "name": "Biology", "slug": "biology" },
  "department": { "id": 1, "name": "Science", "college": { "id": 1, "name": "College of Science" } },
  "creator": { "id": 1, "name": "Admin User" },
  "questions": []
}
```

### Question

```json
{
  "id": 1,
  "question_text": "What is the powerhouse of the cell?",
  "question_image": null,
  "question_type": "multiple_choice",
  "topic_id": 1,
  "created_by": 1,
  "approved": true,
  "answer": "Mitochondria",
  "points": 1,
  "order_number": 1,
  "exam_id": 1,
  "explanation": "Mitochondria produces ATP...",
  "passage_id": null,
  "group_id": null,
  "created_at": "2026-01-15T10:30:00Z",
  "updated_at": "2026-07-14T08:00:00Z",
  "topic": { "id": 1, "topic_name": "Cell Biology" },
  "options": [
    { "id": 1, "option_text": "Nucleus", "is_correct": false },
    { "id": 2, "option_text": "Mitochondria", "is_correct": true },
    { "id": 3, "option_text": "Ribosome", "is_correct": false },
    { "id": 4, "option_text": "Golgi apparatus", "is_correct": false }
  ],
  "matching_pairs": [],
  "creator": { "id": 1, "name": "Admin User", "role": "admin" },
  "images": [],
  "difficulty_index": 0.75,
  "difficulty_level": "medium",
  "is_approved": true,
  "has_image": false,
  "question_type_label": "Multiple Choice",
  "approval_status": {
    "approved": true,
    "status": "Approved",
    "badge_color": "green",
    "can_be_used_in_exams": true
  },
  "is_multiple_choice": true,
  "is_true_false": false,
  "is_essay": false
}
```

### ExamAttempt

```json
{
  "id": 1,
  "student_id": 1,
  "exam_id": 1,
  "start_time": "2026-07-14T10:00:00Z",
  "end_time": "2026-07-14T10:45:00Z",
  "score": 85,
  "total_questions": 20,
  "correct_answers": 17,
  "status": "completed",
  "time_taken": 2700,
  "created_at": "2026-07-14T10:00:00Z",
  "updated_at": "2026-07-14T10:45:00Z",
  "student": { "id": 1, "name": "John Doe", "email": "john@example.com", "role": "student" },
  "exam": { "id": 1, "exam_title": "Biology Midterm", "total_time": 60 },
  "exam_category": { "id": 1, "name": "Biology" },
  "student_answers": [
    { "id": 1, "question_id": 1, "selected_option_id": 2, "is_correct": true }
  ],
  "accuracy_rate": 85.0,
  "is_completed": true,
  "is_ongoing": false,
  "duration_minutes": 45.0
}
```

### Leaderboard

```json
{
  "id": 1,
  "student_id": 1,
  "exam_id": 1,
  "score": 95,
  "total_questions": 20,
  "correct_answers": 19,
  "time_taken": 1800,
  "rank": 1,
  "student": { "id": 1, "name": "John Doe", "avatar": "..." },
  "exam": { "id": 1, "exam_title": "Biology Midterm" }
}
```

---

## Rate Limits

| Endpoint | Limit |
|----------|-------|
| `/register` | 3 per minute |
| `/login` | 5 per minute |
| `/forgot-password` | 3 per minute |
| `/reset-password` | 5 per minute |
