# Mobile App API Documentation - Exit Exam Category

## Table of Contents
1. [Overview](#overview)
2. [Authentication APIs](#authentication-apis)
3. [Exit Exam APIs](#exit-exam-apis)
4. [Payment APIs](#payment-apis)
5. [Database Schemas](#database-schemas)
6. [Workflows](#workflows)

---

## Overview

This backend is a Laravel-based API system for an exam preparation platform. The mobile app will focus on the **Exit Exam Category** functionality, allowing students to:
- Register and authenticate
- Browse and take exit exams
- Track their exam attempts and results
- Subscribe to premium plans for full access
- Submit payment proofs for manual verification

### Base URL
```
http://your-domain.com/api
```

### Authentication
Most endpoints require authentication using Laravel Sanctum. Include the token in the Authorization header:
```
Authorization: Bearer {token}
```

---

## Authentication APIs

### 1. Register User
**POST** `/api/register`

Create a new user account.

**Request Body:**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "Password123!",
  "password_confirmation": "Password123!",
  "telegram_username": "john_telegram",
  "telegram_chat_id": "123456789",
  "phone_number": "+251911234567"
}
```

**Response (201):**
```json
{
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "john@example.com",
    "role": "student",
    "is_active": true,
    "is_premium": false,
    "created_at": "2024-01-01T00:00:00.000000Z"
  },
  "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "token_type": "Bearer"
}
```

**Rate Limiting:** 3 attempts per minute

---

### 2. Login
**POST** `/api/login`

Authenticate user and receive access token.

**Request Body:**
```json
{
  "email": "john@example.com",
  "password": "Password123!"
}
```

**Response (200):**
```json
{
  "success": true,
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "john@example.com",
    "role": "student",
    "is_active": true,
    "is_premium": false
  },
  "token": "1|xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx",
  "token_type": "Bearer",
  "must_change_password": false
}
```

**Rate Limiting:** 5 attempts per minute

---

### 3. Get Profile
**GET** `/api/profile`

Get current authenticated user profile.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "john@example.com",
    "role": "student",
    "is_active": true,
    "is_premium": false,
    "premium_expires_at": null,
    "telegram_username": "john_telegram",
    "phone_number": "+251911234567"
  }
}
```

---

### 4. Update Profile
**PUT** `/api/profile`

Update user profile information.

**Headers:** `Authorization: Bearer {token}`

**Request Body:**
```json
{
  "name": "John Updated",
  "email": "john.updated@example.com",
  "telegram_username": "john_updated"
}
```

**Response (200):**
```json
{
  "user": {
    "id": 1,
    "name": "John Updated",
    "email": "john.updated@example.com",
    "telegram_username": "john_updated"
  }
}
```

---

### 5. Change Password
**POST** `/api/change-password`

Change user password.

**Headers:** `Authorization: Bearer {token}`

**Request Body:**
```json
{
  "current_password": "Password123!",
  "password": "NewPassword456!",
  "password_confirmation": "NewPassword456!"
}
```

**Password Requirements:**
- Minimum 12 characters
- At least one uppercase letter
- At least one lowercase letter
- At least one number
- At least one special character (@$!%*?&)

**Response (200):**
```json
{
  "message": "Password changed successfully"
}
```

---

### 6. Logout
**POST** `/api/logout`

Revoke current access token.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "message": "Successfully logged out"
}
```

---

### 7. Logout All Devices
**POST** `/api/logout-all`

Revoke all access tokens for the user.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "message": "Successfully logged out from all devices"
}
```

---

### 8. Forgot Password
**POST** `/api/forgot-password`

Request password reset link via email.

**Request Body:**
```json
{
  "email": "john@example.com"
}
```

**Response (200):**
```json
{
  "message": "We have emailed your password reset link to your registered email address!"
}
```

**Rate Limiting:** 3 attempts per hour

---

### 9. Reset Password
**POST** `/api/reset-password`

Reset password using token from email.

**Request Body:**
```json
{
  "email": "john@example.com",
  "token": "reset_token_here",
  "password": "NewPassword456!",
  "password_confirmation": "NewPassword456!"
}
```

**Response (200):**
```json
{
  "message": "Your password has been reset successfully!"
}
```

**Rate Limiting:** 5 attempts per hour

---

## Exit Exam APIs

### 1. Get Exam Categories
**GET** `/api/exam-categories`

Get all exam categories (excluding quiz and real-exam categories for public access).

**Query Parameters:**
- `source_context` (optional): Filter by source context (e.g., 'home', 'www')

**Response (200):**
```json
[
  {
    "id": 1,
    "name": "Exit Exam",
    "slug": "exit-exam",
    "description": "Ethiopian University Entrance Examination",
    "is_real_exam": false,
    "exam_count": 25,
    "question_count": 1500,
    "active_exams": 20
  }
]
```

---

### 2. Get Category Details
**GET** `/api/exam-categories/{id}`

Get details of a specific exam category.

**Response (200):**
```json
{
  "id": 1,
  "name": "Exit Exam",
  "slug": "exit-exam",
  "description": "Ethiopian University Entrance Examination",
  "is_real_exam": false,
  "exams": [...],
  "topics": [...]
}
```

---

### 3. Get Exams by Category
**GET** `/api/exam-categories/{id}/exams`

Get all exams belonging to a specific category.

**Response (200):**
```json
{
  "success": true,
  "category": {
    "id": 1,
    "name": "Exit Exam",
    "description": "Ethiopian University Entrance Examination"
  },
  "data": [
    {
      "id": 1,
      "exam_title": "2016 E.C. Exit Exam",
      "total_time": 120,
      "category_id": 1,
      "questions_count": 100,
      "is_active": true,
      "created_at": "2024-01-01T00:00:00.000000Z"
    }
  ],
  "pagination": {
    "current_page": 1,
    "per_page": 10,
    "total": 25,
    "total_pages": 3
  }
}
```

---

### 4. Get Public Exams
**GET** `/api/exams/public`

Get list of available exams for public access.

**Query Parameters:**
- `category` (optional): Filter by category slug
- `page` (optional): Page number for pagination

**Response (200):**
```json
{
  "data": [
    {
      "id": 1,
      "exam_title": "2016 E.C. Exit Exam",
      "total_time": 120,
      "category": {
        "id": 1,
        "category_name": "Exit Exam",
        "slug": "exit-exam"
      },
      "questions_count": 100,
      "created_at": "2024-01-01T00:00:00.000000Z"
    }
  ],
  "pagination": {
    "current_page": 1,
    "last_page": 3,
    "per_page": 12,
    "total": 25
  }
}
```

---

### 5. Get Exam Details
**GET** `/api/exams/public/{id}`

Get details of a specific exam.

**Response (200):**
```json
{
  "id": 1,
  "exam_title": "2016 E.C. Exit Exam",
  "total_time": 120,
  "category": {
    "id": 1,
    "category_name": "Exit Exam",
    "slug": "exit-exam"
  },
  "questions_count": 100,
  "created_at": "2024-01-01T00:00:00.000000Z"
}
```

---

### 6. Get Exam Questions
**GET** `/api/exams/public/{id}/questions`

Get questions for a specific exam with limit enforcement.

**Headers:** `Authorization: Bearer {token}` (optional for guests)

**Response (200):**
```json
{
  "success": true,
  "data": {
    "exam": {
      "id": 1,
      "exam_title": "2016 E.C. Exit Exam",
      "total_time": 120
    },
    "questions": [
      {
        "id": 1,
        "order_number": 1,
        "points": 1,
        "question": {
          "id": 1,
          "question_text": "What is the capital of Ethiopia?",
          "question_type": "multiple_choice",
          "topic": {
            "id": 1,
            "topic_name": "Geography"
          },
          "options": [
            {
              "id": 1,
              "option_text": "Addis Ababa"
            },
            {
              "id": 2,
              "option_text": "Dire Dawa"
            }
          ]
        }
      }
    ],
    "limit_info": {
      "question_limit": -1,
      "total_questions": 100,
      "showing_questions": 100,
      "has_limit": false,
      "message": "You have full access to all questions."
    },
    "remaining_attempts": 5
  }
}
```

**Limit Enforcement:**
- Guest users: Limited to X questions (configurable)
- Non-premium users: Limited to Y questions (configurable)
- Premium users: Unlimited access

---

### 7. Start Exam Attempt
**POST** `/api/exams/public/{id}/start`

Start a new exam attempt.

**Headers:** `Authorization: Bearer {token}`

**Request Body:**
```json
{
  "password": "exam_password_if_required",
  "mode": "study"
}
```

**Modes:**
- `study`: Practice mode (no time limit, shows answers)
- `test`: Standard mode (time limit, no answers shown)
- `gaming`: Competitive mode (premium only, leaderboard enabled)

**Response (200):**
```json
{
  "message": "Exam attempt started successfully",
  "attempt": {
    "id": 1,
    "exam_id": 1,
    "total_questions": 100,
    "status": "started",
    "exam_mode_id": 1,
    "mode": "study",
    "start_time": "2024-01-01T10:00:00.000000Z"
  },
  "remaining_attempts": 4,
  "access_info": {
    "question_limit": -1,
    "questions_accessible": 100,
    "total_questions": 100
  }
}
```

**Daily Attempt Limits:**
- Guest users: Limited to X attempts per day
- Non-premium users: Limited to Y attempts per day
- Premium users: Unlimited attempts

---

### 8. Submit Exam Attempt
**POST** `/api/exams/public/attempt/{id}/submit`

Submit exam answers and get results.

**Headers:** `Authorization: Bearer {token}`

**Request Body:**
```json
{
  "answers": [
    {
      "question_id": 1,
      "selected_option_id": 1
    },
    {
      "question_id": 2,
      "selected_option_id": 3
    }
  ],
  "time_taken": 3600
}
```

**Response (200):**
```json
{
  "message": "Exam submitted successfully",
  "result": {
    "score": 85.5,
    "correct_answers": 85,
    "wrong_answers": 10,
    "skipped_answers": 5,
    "total_questions": 100
  },
  "remaining_attempts": 4
}
```

---

### 9. Get My Exam Attempts
**GET** `/api/student/exam-attempts`

Get current user's exam attempt history.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "data": [
    {
      "id": 1,
      "exam_id": 1,
      "exam_title": "2016 E.C. Exit Exam",
      "score": 85.5,
      "status": "completed",
      "start_time": "2024-01-01T10:00:00.000000Z",
      "end_time": "2024-01-01T11:00:00.000000Z",
      "time_taken": 3600
    }
  ]
}
```

---

### 10. Get My Answers
**GET** `/api/student/answers`

Get current user's answer history.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "data": [
    {
      "id": 1,
      "question_id": 1,
      "question_text": "What is the capital of Ethiopia?",
      "selected_option": "Addis Ababa",
      "is_correct": true,
      "points": 1,
      "answered_at": "2024-01-01T10:30:00.000000Z"
    }
  ]
}
```

---

### 11. Get My Performance
**GET** `/api/student/answers/performance`

Get current user's performance statistics.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "total_attempts": 50,
  "total_questions_answered": 5000,
  "correct_answers": 4250,
  "wrong_answers": 750,
  "average_score": 85.0,
  "best_score": 95.0,
  "recent_performance": [
    {
      "date": "2024-01-01",
      "score": 85.5
    }
  ]
}
```

---

## Payment APIs

### 1. Get Available Plans
**GET** `/api/plans`

Get all available subscription plans.

**Response (200):**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Free",
      "price": 0,
      "currency": "ETB",
      "duration_days": 365,
      "billing_cycle": "yearly",
      "is_premium": false,
      "description": "Basic access with limited questions",
      "is_active": true,
      "features": {
        "daily_exam_limit": 3,
        "question_limit": 10
      }
    },
    {
      "id": 2,
      "name": "Premium",
      "price": 200,
      "currency": "ETB",
      "duration_days": 365,
      "billing_cycle": "yearly",
      "is_premium": true,
      "description": "Full access to all exams and questions",
      "is_active": true,
      "features": {
        "daily_exam_limit": -1,
        "question_limit": -1
      }
    }
  ]
}
```

---

### 2. Get My Subscription
**GET** `/api/subscriptions/my`

Get current user's subscription status.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "success": true,
  "data": {
    "subscription": {
      "id": 1,
      "plan_id": 2,
      "start_date": "2024-01-01T00:00:00.000000Z",
      "end_date": "2025-01-01T00:00:00.000000Z",
      "status": "active",
      "source": "payment",
      "plan": {
        "id": 2,
        "name": "Premium",
        "price": 200
      }
    },
    "is_premium": true,
    "premium_expires_at": "2025-01-01T00:00:00.000000Z"
  }
}
```

---

### 3. Initiate Payment
**POST** `/api/payments/initiate`

Initiate a payment for a subscription plan.

**Headers:** `Authorization: Bearer {token}`

**Request Body:**
```json
{
  "plan_id": 2
}
```

**Response (201):**
```json
{
  "message": "Payment initiated successfully",
  "payment": {
    "id": 1,
    "user_id": 1,
    "plan_id": 2,
    "amount": "200.00",
    "status": "pending"
  },
  "plan": {
    "id": 2,
    "name": "Premium",
    "price": "200.00"
  }
}
```

---

### 4. Submit Payment Proof
**POST** `/api/payments/submit-proof`

Submit payment proof (screenshot) for manual verification.

**Headers:** `Authorization: Bearer {token}`

**Request Body (multipart/form-data):**
```
plan_id: 2
amount: 200
transaction_id: TXN123456789
payment_method: Telebirr
screenshot: [image file]
notes: Payment made via Telebirr
```

**Response (201):**
```json
{
  "success": true,
  "message": "Payment proof submitted successfully and is pending review.",
  "payment": {
    "id": 1,
    "user_id": 1,
    "plan_id": 2,
    "amount": "200.00",
    "transaction_id": "TXN123456789",
    "payment_method": "Telebirr",
    "screenshot": "/payments/proofs/screenshot.jpg",
    "notes": "Payment made via Telebirr",
    "status": "pending"
  }
}
```

---

### 5. Get My Payments
**GET** `/api/payments/my`

Get current user's payment history.

**Headers:** `Authorization: Bearer {token}`

**Response (200):**
```json
{
  "payments": {
    "data": [
      {
        "id": 1,
        "user_id": 1,
        "plan_id": 2,
        "amount": "200.00",
        "transaction_id": "TXN123456789",
        "payment_method": "Telebirr",
        "screenshot": "/payments/proofs/screenshot.jpg",
        "status": "approved",
        "admin_id": 1,
        "created_at": "2024-01-01T00:00:00.000000Z",
        "plan": {
          "id": 2,
          "name": "Premium",
          "price": "200.00"
        }
      }
    ],
    "pagination": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 10,
      "total": 1
    }
  }
}
```

---

## Database Schemas

### Users Table
```sql
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role_id BIGINT UNSIGNED,
    telegram_username VARCHAR(255) NULL,
    telegram_chat_id VARCHAR(255) NULL,
    telegram_user_id VARCHAR(255) NULL,
    telegram_link_code VARCHAR(255) NULL,
    telegram_link_expires_at TIMESTAMP NULL,
    is_active BOOLEAN DEFAULT TRUE,
    is_premium BOOLEAN DEFAULT FALSE,
    premium_expires_at TIMESTAMP NULL,
    google_id VARCHAR(255) NULL,
    avatar VARCHAR(255) NULL,
    must_change_password BOOLEAN DEFAULT FALSE,
    phone_number VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
);
```

### Exam Categories Table
```sql
CREATE TABLE exam_categories (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NULL,
    description TEXT NULL,
    is_real_exam BOOLEAN DEFAULT FALSE,
    encrypted_name TEXT NULL,
    encrypted_description TEXT NULL,
    time_limit_minutes INT NULL,
    has_countdown BOOLEAN DEFAULT FALSE,
    countdown_type VARCHAR(255) NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL
);
```

### Exams Table
```sql
CREATE TABLE exams (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_title VARCHAR(255) NOT NULL,
    academic_year VARCHAR(255) NULL,
    description TEXT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    department_id BIGINT UNSIGNED NULL,
    password VARCHAR(255) NULL,
    total_time INT NOT NULL,
    passing_percentage INT NULL,
    points_per_question INT NULL,
    created_by BIGINT UNSIGNED NULL,
    is_active BOOLEAN DEFAULT TRUE,
    is_daily_quiz BOOLEAN DEFAULT FALSE,
    quiz_date DATE NULL,
    is_premium BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (category_id) REFERENCES exam_categories(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);
```

### Topics Table
```sql
CREATE TABLE topics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    topic_name VARCHAR(255) NOT NULL,
    category_id BIGINT UNSIGNED NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (category_id) REFERENCES exam_categories(id) ON DELETE SET NULL
);
```

### Questions Table
```sql
CREATE TABLE questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id BIGINT UNSIGNED NULL,
    topic_id BIGINT UNSIGNED NULL,
    question_text TEXT NOT NULL,
    question_image VARCHAR(255) NULL,
    question_type ENUM('multiple_choice', 'true_false', 'matching', 'essay', 'blank') NOT NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    approved BOOLEAN DEFAULT FALSE,
    order_number INT DEFAULT 0,
    points INT NULL DEFAULT 1,
    answer TEXT NULL,
    instruction_id BIGINT UNSIGNED NULL,
    group_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (topic_id) REFERENCES topics(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
);
```

### Question Options Table
```sql
CREATE TABLE question_options (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id BIGINT UNSIGNED NOT NULL,
    option_text TEXT NOT NULL,
    is_correct BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
);
```

### Exam Questions Pivot Table
```sql
CREATE TABLE exam_questions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exam_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    order_number INT NULL,
    points INT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    UNIQUE KEY unique_exam_question (exam_id, question_id)
);
```

### Exam Attempts Table
```sql
CREATE TABLE exam_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id BIGINT UNSIGNED NULL,
    exam_id BIGINT UNSIGNED NOT NULL,
    exam_mode_id BIGINT UNSIGNED NULL,
    status ENUM('started', 'completed', 'abandoned') DEFAULT 'started',
    score DECIMAL(8, 2) NULL,
    correct_answers INT NULL,
    wrong_answers INT NULL,
    skipped_answers INT NULL,
    total_questions INT NULL,
    start_time TIMESTAMP NULL,
    end_time TIMESTAMP NULL,
    time_taken INT NULL,
    session_id VARCHAR(255) NULL,
    extra_time INT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_mode_id) REFERENCES exam_modes(id) ON DELETE SET NULL
);
```

### Student Answers Table
```sql
CREATE TABLE student_answers (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    selected_option_id BIGINT UNSIGNED NULL,
    selected_option VARCHAR(255) NULL,
    answer_text TEXT NULL,
    is_correct BOOLEAN DEFAULT FALSE,
    points INT NULL,
    answered_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    FOREIGN KEY (attempt_id) REFERENCES exam_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    FOREIGN KEY (selected_option_id) REFERENCES question_options(id) ON DELETE SET NULL
);
```

### Plans Table
```sql
CREATE TABLE plans (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    duration_days INT NOT NULL,
    description TEXT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    feature_limits JSON NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

### Subscription Payments Table
```sql
CREATE TABLE subscription_payments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    transaction_id VARCHAR(255) NULL,
    payment_method VARCHAR(255) NULL,
    screenshot VARCHAR(255) NULL,
    notes TEXT NULL,
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    admin_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
);
```

### Subscriptions Table
```sql
CREATE TABLE subscriptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    plan_id BIGINT UNSIGNED NULL,
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL,
    status ENUM('active', 'expired', 'cancelled') DEFAULT 'active',
    source ENUM('payment', 'admin', 'giveaway') NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);
```

### Roles Table
```sql
CREATE TABLE roles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL UNIQUE,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

---

## Workflows

### 1. User Registration & Authentication Flow

```
1. User submits registration data
   POST /api/register
   ↓
2. Server validates input
   ↓
3. Creates user account with 'student' role
   ↓
4. Generates authentication token
   ↓
5. Returns user data and token
   ↓
6. Mobile app stores token securely
   ↓
7. User can now access protected endpoints
```

**Key Points:**
- Password must be hashed before storage
- Token expires after 2 hours (configurable)
- User activity is logged for security monitoring
- Telegram notification sent to admins on new registration

---

### 2. Exit Exam Browsing & Taking Flow

```
1. User browses exam categories
   GET /api/exam-categories
   ↓
2. User selects Exit Exam category
   GET /api/exam-categories/{id}
   ↓
3. User views available exams in category
   GET /api/exam-categories/{id}/exams
   ↓
4. User selects an exam
   GET /api/exams/public/{id}
   ↓
5. User starts exam attempt
   POST /api/exams/public/{id}/start
   ↓
6. Server checks:
   - User authentication
   - Premium status (if required)
   - Daily attempt limits
   - Password (if protected)
   ↓
7. Server returns exam questions
   GET /api/exams/public/{id}/questions
   ↓
8. User answers questions
   ↓
9. User submits answers
   POST /api/exams/public/attempt/{id}/submit
   ↓
10. Server evaluates answers (server-side)
   ↓
11. Server calculates score
   ↓
12. Server returns results
   ↓
13. User can view attempt history
   GET /api/student/exam-attempts
```

**Key Points:**
- Question limits enforced based on user type
- Daily attempt limits enforced
- Server-side answer evaluation prevents cheating
- Real exam categories require password
- Quiz/gaming categories require premium

---

### 3. Payment & Subscription Flow

```
1. User views available plans
   GET /api/plans
   ↓
2. User selects Premium plan
   ↓
3. User initiates payment
   POST /api/payments/initiate
   ↓
4. Server creates pending payment record
   ↓
5. User makes payment via external method (Telebirr, Bank, etc.)
   ↓
6. User takes screenshot of payment confirmation
   ↓
7. User submits payment proof
   POST /api/payments/submit-proof
   ↓
8. Server stores screenshot and payment details
   ↓
9. Telegram notification sent to admins
   ↓
10. Admin reviews payment in admin panel
   ↓
11. Admin approves or rejects payment
   ↓
12. IF APPROVED:
    - Payment status updated to 'approved'
    - Subscription record created
    - User premium status activated
    - User notified via email/Telegram
   ↓
13. IF REJECTED:
    - Payment status updated to 'rejected'
    - User notified with reason
    - User can resubmit payment proof
   ↓
14. User can check subscription status
   GET /api/subscriptions/my
```

**Key Points:**
- Manual payment verification process
- Screenshot stored in public storage
- Admin approval required for activation
- Subscription duration based on plan
- Premium expires after duration ends
- Telegram notifications for admin alerts

---

### 4. Premium Access Control Flow

```
1. User attempts to access premium content
   ↓
2. Server checks user authentication
   ↓
3. Server checks user premium status:
   - Check is_premium flag
   - Check premium_expires_at date
   - Check active subscription
   ↓
4. IF NOT PREMIUM:
    - Enforce question limits
    - Enforce daily attempt limits
    - Show upgrade prompt
   ↓
5. IF PREMIUM:
    - Full access to all questions
    - Unlimited exam attempts
    - Access to gaming/quiz categories
   ↓
6. Server returns appropriate content
```

**Premium Benefits:**
- Unlimited question access
- Unlimited daily exam attempts
- Access to quiz/gaming categories
- Access to premium templates
- Priority support

---

### 5. Answer Evaluation Flow

```
1. User submits exam answers
   POST /api/exams/public/attempt/{id}/submit
   ↓
2. Server validates attempt ownership
   ↓
3. Server retrieves correct answers from database
   ↓
4. Server compares user answers with correct answers
   ↓
5. Server calculates:
   - Correct answers count
   - Wrong answers count
   - Skipped answers count
   - Total score (percentage)
   - Points earned
   ↓
6. Server updates exam_attempt record
   ↓
7. Server creates student_answer records
   ↓
8. Server returns results to user
   ↓
9. User can review detailed answers
   GET /api/student/answers
```

**Security Measures:**
- Server-side evaluation (client cannot manipulate score)
- Answer validation against database
- Attempt ownership verification
- Session-based security for guests

---

## Error Handling

### Standard Error Response Format
```json
{
  "success": false,
  "message": "Error description",
  "errors": {
    "field_name": ["Validation error message"]
  }
}
```

### Common HTTP Status Codes
- `200` - Success
- `201` - Created
- `400` - Bad Request
- `401` - Unauthorized
- `403` - Forbidden
- `404` - Not Found
- `422` - Validation Error
- `500` - Server Error

### Common Error Scenarios

**Authentication Errors:**
- Invalid credentials: 401
- Token expired: 401
- Account inactive: 403
- Rate limit exceeded: 429

**Exam Access Errors:**
- Daily limit exceeded: 403
- Premium required: 403
- Password required: 403
- Exam not found: 404

**Payment Errors:**
- Invalid plan: 422
- Payment not pending: 400
- Invalid screenshot: 422

---

## Rate Limiting

### Endpoints with Rate Limiting
- `/api/register`: 3 attempts per minute
- `/api/login`: 5 attempts per minute
- `/api/forgot-password`: 3 attempts per hour
- `/api/reset-password`: 5 attempts per hour

### Response Headers
```
X-RateLimit-Limit: 5
X-RateLimit-Remaining: 3
X-RateLimit-Reset: 1640995200
```

---

## Security Features

### Authentication
- Laravel Sanctum for token-based authentication
- Token expiration after 2 hours
- Password hashing using bcrypt
- Password complexity requirements

### Authorization
- Role-based access control (RBAC)
- Middleware for role verification
- Resource ownership validation

### Data Protection
- Encrypted exam categories for real exams
- Server-side answer evaluation
- SQL injection prevention via Eloquent ORM
- XSS protection via input sanitization

### Monitoring
- User activity logging
- Failed login attempt tracking
- Telegram notifications for critical events

---

## Testing Notes

### Test Credentials
```
Email: test@example.com
Password: TestPassword123!
```

### Test Exam Category
```
Slug: exit-exam
Name: Exit Exam
```

### Test Plan
```
ID: 1 (Free)
ID: 2 (Premium - 200 ETB/year)
```

---

## Mobile App Integration Tips

### Token Storage
- Store token securely (Keychain for iOS, Keystore for Android)
- Refresh token before expiration
- Clear token on logout

### Offline Support
- Cache exam categories and exams
- Sync answers when online
- Handle network errors gracefully

### User Experience
- Show remaining attempts
- Display premium upgrade prompts
- Provide exam countdown timer
- Show progress during exam

### Error Handling
- Display user-friendly error messages
- Implement retry logic for failed requests
- Handle rate limit errors with countdown

---

## Support & Contact

For API issues or questions, contact:
- Email: support@ofijan.com
- Telegram: @ofijan_support

---

**Last Updated:** January 2024
**API Version:** 1.0.0
