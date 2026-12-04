# GAT Exam App API Documentation

## Overview

This document provides a comprehensive guide for mobile app developers to integrate with the GAT (Graduate Admission Test) exam system. The API covers authentication, exam browsing, question display, exam attempts, and payment workflows.

## Base URL

```
https://your-domain.com/api
```

## Authentication

Most endpoints require authentication using Bearer tokens. Include the token in the Authorization header:

```
Authorization: Bearer {token}
```

---

## Complete Workflow

```
1. User Registration/Login
   ↓
2. Browse GAT Exam Category
   ↓
3. View Available GAT Exams
   ↓
4. Select Exam & View Questions
   ↓
5. Start Exam Attempt
   ↓
6. Submit Answers
   ↓
7. Complete Exam
   ↓
8. View Results
   ↓
9. Purchase Premium (Optional)
   ↓
10. Access Premium Features
```

---

## 1. Authentication Endpoints

### 1.1 Register User

**Endpoint:** `POST /register`

**Description:** Create a new user account

**Authentication:** Not required

**Rate Limit:** 3 attempts per minute

**Request Body (JSON):**
```json
{
  "name": "John Doe",
  "email": "john@example.com",
  "password": "password123",
  "password_confirmation": "password123",
  "phone": "251911234567"
}
```

**Success Response (201):**
```json
{
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "john@example.com",
    "phone": "251911234567",
    "is_premium": false,
    "created_at": "2026-06-02T00:00:00.000000Z"
  },
  "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
}
```

**Error Response (422):**
```json
{
  "errors": {
    "email": ["The email has already been taken."],
    "password": ["The password must be at least 8 characters."]
  }
}
```

---

### 1.2 Login

**Endpoint:** `POST /login`

**Description:** Authenticate user and receive access token

**Authentication:** Not required

**Rate Limit:** 5 attempts per minute

**Request Body (JSON):**
```json
{
  "email": "john@example.com",
  "password": "password123"
}
```

**Success Response (200):**
```json
{
  "user": {
    "id": 1,
    "name": "John Doe",
    "email": "john@example.com",
    "is_premium": false,
    "premium_expires_at": null
  },
  "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9..."
}
```

**Error Response (401):**
```json
{
  "error": "Invalid credentials"
}
```

---

### 1.3 Get User Profile

**Endpoint:** `GET /profile`

**Description:** Get current authenticated user's profile

**Authentication:** Required (Bearer token)

**Response (200):**
```json
{
  "id": 1,
  "name": "John Doe",
  "email": "john@example.com",
  "phone": "251911234567",
  "is_premium": false,
  "premium_expires_at": null,
  "created_at": "2026-06-02T00:00:00.000000Z"
}
```

---

### 1.4 Update Profile

**Endpoint:** `PUT /profile`

**Description:** Update user profile information

**Authentication:** Required (Bearer token)

**Request Body (JSON):**
```json
{
  "name": "John Updated",
  "phone": "251911234568"
}
```

**Success Response (200):**
```json
{
  "message": "Profile updated successfully",
  "user": {
    "id": 1,
    "name": "John Updated",
    "email": "john@example.com",
    "phone": "251911234568"
  }
}
```

---

### 1.5 Logout

**Endpoint:** `POST /logout`

**Description:** Logout user and invalidate token

**Authentication:** Required (Bearer token)

**Success Response (200):**
```json
{
  "message": "Logged out successfully"
}
```

---

## 2. Exam Category Endpoints

### 2.1 Get All Exam Categories

**Endpoint:** `GET /exam-categories`

**Description:** Retrieve all exam categories including GAT

**Authentication:** Not required

**Response (200):**
```json
{
  "categories": [
    {
      "id": 1,
      "name": "Engineering",
      "description": "Engineering entrance exams",
      "created_at": "2026-06-02T00:00:00.000000Z"
    },
    {
      "id": 7,
      "name": "GAT",
      "description": "Graduate Admission Test",
      "created_at": "2026-06-02T00:00:00.000000Z"
    }
  ]
}
```

---

### 2.2 Get GAT Category Details

**Endpoint:** `GET /exam-categories/{id}`

**Description:** Get specific exam category details

**Authentication:** Not required

**Parameters:**
- `id` (path parameter) - Category ID (GAT category ID is 7)

**Response (200):**
```json
{
  "category": {
    "id": 7,
    "name": "GAT",
    "description": "Graduate Admission Test",
    "created_at": "2026-06-02T00:00:00.000000Z"
  }
}
```

---

### 2.3 Get Exams by Category

**Endpoint:** `GET /exam-categories/{id}/exams`

**Description:** Get all exams under a specific category (e.g., GAT)

**Authentication:** Not required

**Parameters:**
- `id` (path parameter) - Category ID (use 7 for GAT)

**Response (200):**
```json
{
  "exams": [
    {
      "id": 1,
      "title": "GAT Practice Test 1",
      "description": "Practice test for GAT preparation",
      "category_id": 7,
      "duration_minutes": 60,
      "total_questions": 50,
      "passing_score": 30,
      "is_premium": false,
      "created_at": "2026-06-02T00:00:00.000000Z"
    },
    {
      "id": 2,
      "title": "GAT Practice Test 2",
      "description": "Advanced GAT practice test",
      "category_id": 7,
      "duration_minutes": 90,
      "total_questions": 100,
      "passing_score": 60,
      "is_premium": true,
      "created_at": "2026-06-02T00:00:00.000000Z"
    }
  ]
}
```

---

## 3. Exam Endpoints

### 3.1 Get All Exams

**Endpoint:** `GET /exams`

**Description:** Retrieve all available exams

**Authentication:** Not required

**Query Parameters:**
- `category_id` (optional) - Filter by category ID
- `is_premium` (optional) - Filter by premium status (true/false)

**Response (200):**
```json
{
  "exams": [
    {
      "id": 1,
      "title": "GAT Practice Test 1",
      "description": "Practice test for GAT preparation",
      "category_id": 7,
      "duration_minutes": 60,
      "total_questions": 50,
      "passing_score": 30,
      "is_premium": false,
      "created_at": "2026-06-02T00:00:00.000000Z"
    }
  ]
}
```

---

### 3.2 Get Exam Details

**Endpoint:** `GET /exams/{id}`

**Description:** Get detailed information about a specific exam

**Authentication:** Not required

**Parameters:**
- `id` (path parameter) - Exam ID

**Response (200):**
```json
{
  "exam": {
    "id": 1,
    "title": "GAT Practice Test 1",
    "description": "Practice test for GAT preparation",
    "category_id": 7,
    "duration_minutes": 60,
    "total_questions": 50,
    "passing_score": 30,
    "is_premium": false,
    "instructions": "Read each question carefully and select the best answer.",
    "created_at": "2026-06-02T00:00:00.000000Z",
    "category": {
      "id": 7,
      "name": "GAT"
    }
  }
}
```

---

### 3.3 Get Exam with Questions

**Endpoint:** `GET /exams/{id}/questions`

**Description:** Get exam details along with all questions

**Authentication:** Not required

**Parameters:**
- `id` (path parameter) - Exam ID

**Response (200):**
```json
{
  "exam": {
    "id": 1,
    "title": "GAT Practice Test 1",
    "duration_minutes": 60,
    "total_questions": 50
  },
  "questions": [
    {
      "id": 1,
      "question_text": "What is the capital of Ethiopia?",
      "question_type": "multiple_choice",
      "points": 1,
      "options": [
        {
          "id": 1,
          "option_text": "Addis Ababa",
          "is_correct": true
        },
        {
          "id": 2,
          "option_text": "Dire Dawa",
          "is_correct": false
        },
        {
          "id": 3,
          "option_text": "Mekelle",
          "is_correct": false
        },
        {
          "id": 4,
          "option_text": "Bahir Dar",
          "is_correct": false
        }
      ]
    }
  ]
}
```

---

## 4. Student Exam Attempt Endpoints

### 4.1 Start Exam Attempt

**Endpoint:** `POST /student/exams/{examId}/start`

**Description:** Start a new exam attempt for the current user

**Authentication:** Required (Bearer token, Student role)

**Parameters:**
- `examId` (path parameter) - Exam ID

**Request Body (JSON):**
```json
{}
```

**Success Response (201):**
```json
{
  "message": "Exam started successfully",
  "attempt": {
    "id": 1,
    "exam_id": 1,
    "user_id": 1,
    "start_time": "2026-06-02T10:00:00.000000Z",
    "end_time": null,
    "status": "in_progress",
    "score": null
  },
  "exam": {
    "id": 1,
    "title": "GAT Practice Test 1",
    "duration_minutes": 60
  }
}
```

**Error Response (403):**
```json
{
  "error": "You need a premium subscription to access this exam"
}
```

---

### 4.2 Submit Answer

**Endpoint:** `POST /student/exams/attempts/{attemptId}/answer`

**Description:** Submit an answer for a specific question in an exam attempt

**Authentication:** Required (Bearer token, Student role)

**Parameters:**
- `attemptId` (path parameter) - Exam attempt ID

**Request Body (JSON):**
```json
{
  "question_id": 1,
  "option_id": 1,
  "time_spent": 30
}
```

**Success Response (200):**
```json
{
  "message": "Answer submitted successfully",
  "answer": {
    "id": 1,
    "attempt_id": 1,
    "question_id": 1,
    "option_id": 1,
    "is_correct": true,
    "time_spent": 30
  }
}
```

---

### 4.3 Complete Exam

**Endpoint:** `POST /student/exams/attempts/{attemptId}/complete`

**Description:** Complete an exam attempt and calculate final score

**Authentication:** Required (Bearer token, Student role)

**Parameters:**
- `attemptId` (path parameter) - Exam attempt ID

**Request Body (JSON):**
```json
{}
```

**Success Response (200):**
```json
{
  "message": "Exam completed successfully",
  "attempt": {
    "id": 1,
    "exam_id": 1,
    "user_id": 1,
    "start_time": "2026-06-02T10:00:00.000000Z",
    "end_time": "2026-06-02T11:00:00.000000Z",
    "status": "completed",
    "score": 45,
    "total_questions": 50,
    "percentage": 90,
    "passed": true
  }
}
```

---

### 4.4 Get My Exam Attempts

**Endpoint:** `GET /student/exam-attempts`

**Description:** Get current user's exam attempt history

**Authentication:** Required (Bearer token, Student role)

**Query Parameters:**
- `status` (optional) - Filter by status (in_progress, completed)
- `exam_id` (optional) - Filter by exam ID

**Response (200):**
```json
{
  "attempts": [
    {
      "id": 1,
      "exam": {
        "id": 1,
        "title": "GAT Practice Test 1"
      },
      "start_time": "2026-06-02T10:00:00.000000Z",
      "end_time": "2026-06-02T11:00:00.000000Z",
      "status": "completed",
      "score": 45,
      "total_questions": 50,
      "percentage": 90,
      "passed": true
    }
  ]
}
```

---

## 5. Payment Endpoints

### 5.1 Get Plans

**Endpoint:** `GET /plans`

**Description:** Retrieve all available subscription plans

**Authentication:** Not required

**Response (200):**
```json
{
  "plans": [
    {
      "id": 1,
      "name": "Monthly Premium",
      "price": "199.00",
      "duration_days": 30,
      "description": "Access all premium features for 30 days",
      "is_active": true
    },
    {
      "id": 2,
      "name": "Yearly Premium",
      "price": "1999.00",
      "duration_days": 365,
      "description": "Access all premium features for 365 days",
      "is_active": true
    }
  ]
}
```

---

### 5.2 Get Payment Accounts

**Endpoint:** `GET /payment-accounts`

**Description:** Retrieve all active payment accounts (bank accounts, mobile money)

**Authentication:** Not required

**Response (200):**
```json
{
  "accounts": [
    {
      "id": 1,
      "name": "CBE",
      "account_number": "1000180359064",
      "account_holder_name": "Kebede Guta",
      "bank_name": "Commercial Bank of Ethiopia",
      "account_type": "bank",
      "instructions": "Deposit at any CBE branch or use CBE mobile banking",
      "is_active": true
    },
    {
      "id": 2,
      "name": "Telebirr",
      "account_number": "0905180028",
      "account_holder_name": "Millon Isme",
      "bank_name": "Ethio Telecom",
      "account_type": "telebirr",
      "instructions": "Pay using Telebirr app or USSD *994#",
      "is_active": true
    }
  ]
}
```

---

### 5.3 Submit Payment Proof

**Endpoint:** `POST /payments/submit-proof`

**Description:** Submit payment proof with screenshot for admin review

**Authentication:** Required (Bearer token)

**Request Body (multipart/form-data):**
```
plan_id: integer (required)
amount: number (required, min: 0)
transaction_id: string (required, unique)
payment_method: string (required)
screenshot: file (required, image: jpg/jpeg/png, max: 4MB)
notes: string (optional)
```

**Example Request:**
```javascript
const formData = new FormData();
formData.append('plan_id', 1);
formData.append('amount', '199.00');
formData.append('transaction_id', 'TXN123456789');
formData.append('payment_method', 'CBE');
formData.append('screenshot', fileObject);
formData.append('notes', 'Payment made via CBE mobile banking');

const response = await fetch('/api/payments/submit-proof', {
  method: 'POST',
  headers: {
    'Authorization': `Bearer ${token}`,
  },
  body: formData
});
```

**Success Response (201):**
```json
{
  "success": true,
  "message": "Payment proof submitted successfully and is pending review.",
  "payment": {
    "id": 1,
    "user_id": 5,
    "plan_id": 1,
    "amount": "199.00",
    "transaction_id": "TXN123456789",
    "payment_method": "CBE",
    "screenshot": "payments/proofs/abc123.jpg",
    "status": "pending"
  }
}
```

---

### 5.4 Get My Payments

**Endpoint:** `GET /payments/my`

**Description:** Retrieve current user's payment history

**Authentication:** Required (Bearer token)

**Response (200):**
```json
{
  "payments": {
    "data": [
      {
        "id": 1,
        "user_id": 5,
        "plan_id": 1,
        "amount": "199.00",
        "transaction_id": "TXN123456789",
        "payment_method": "CBE",
        "status": "approved",
        "created_at": "2026-06-02T08:30:00.000000Z",
        "plan": {
          "id": 1,
          "name": "Monthly Premium",
          "price": "199.00",
          "duration_days": 30
        }
      }
    ]
  }
}
```

---

## 6. Performance & Analytics Endpoints

### 6.1 Get My Performance

**Endpoint:** `GET /student/performance`

**Description:** Get current user's overall performance statistics

**Authentication:** Required (Bearer token, Student role)

**Response (200):**
```json
{
  "performance": {
    "total_exams_taken": 10,
    "total_questions_answered": 500,
    "average_score": 75,
    "highest_score": 95,
    "lowest_score": 60,
    "pass_rate": 80,
    "total_time_spent": 600
  }
}
```

---

### 6.2 Get Topic Performance

**Endpoint:** `GET /student/topic-performance`

**Description:** Get user's performance by topic/subject

**Authentication:** Required (Bearer token, Student role)

**Query Parameters:**
- `topic_id` (optional) - Filter by specific topic

**Response (200):**
```json
{
  "topic_performance": [
    {
      "topic": "Mathematics",
      "total_questions": 100,
      "correct_answers": 80,
      "accuracy": 80,
      "average_time_per_question": 45
    },
    {
      "topic": "English",
      "total_questions": 100,
      "correct_answers": 85,
      "accuracy": 85,
      "average_time_per_question": 30
    }
  ]
}
```

---

## Frontend Implementation Guide

### Step 1: User Registration/Login

```javascript
// Register
async function register(userData) {
  const response = await fetch('/api/register', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(userData)
  });
  const data = await response.json();
  if (response.ok) {
    localStorage.setItem('auth_token', data.token);
    return data.user;
  }
  throw new Error(data.errors);
}

// Login
async function login(email, password) {
  const response = await fetch('/api/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email, password })
  });
  const data = await response.json();
  if (response.ok) {
    localStorage.setItem('auth_token', data.token);
    return data.user;
  }
  throw new Error(data.error);
}
```

---

### Step 2: Fetch GAT Exams

```javascript
async function getGATExams() {
  const response = await fetch('/api/exam-categories/7/exams');
  const data = await response.json();
  return data.exams;
}
```

---

### Step 3: Start Exam

```javascript
async function startExam(examId) {
  const token = localStorage.getItem('auth_token');
  const response = await fetch(`/api/student/exams/${examId}/start`, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${token}`,
      'Content-Type': 'application/json'
    }
  });
  const data = await response.json();
  return data.attempt;
}
```

---

### Step 4: Submit Answer

```javascript
async function submitAnswer(attemptId, questionId, optionId, timeSpent) {
  const token = localStorage.getItem('auth_token');
  const response = await fetch(`/api/student/exams/attempts/${attemptId}/answer`, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${token}`,
      'Content-Type': 'application/json'
    },
    body: JSON.stringify({
      question_id: questionId,
      option_id: optionId,
      time_spent: timeSpent
    })
  });
  return await response.json();
}
```

---

### Step 5: Complete Exam

```javascript
async function completeExam(attemptId) {
  const token = localStorage.getItem('auth_token');
  const response = await fetch(`/api/student/exams/attempts/${attemptId}/complete`, {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${token}`,
      'Content-Type': 'application/json'
    }
  });
  const data = await response.json();
  return data.attempt;
}
```

---

## Error Handling

### Common Error Codes

- **200** - Success
- **201** - Created
- **401** - Unauthorized (missing or invalid token)
- **403** - Forbidden (insufficient permissions or premium required)
- **404** - Not Found (resource doesn't exist)
- **422** - Validation Error (invalid request data)
- **500** - Server Error

### Error Response Format

```json
{
  "error": "Error message",
  "errors": {
    "field_name": ["Validation error message"]
  }
}
```

---

## Best Practices

1. **Always validate user input** before sending to API
2. **Store authentication token securely** (use secure storage)
3. **Handle token expiration** by redirecting to login
4. **Display loading states** during API calls
5. **Implement retry logic** for failed requests
6. **Cache exam data** to reduce API calls
7. **Handle network errors** gracefully
8. **Use HTTPS** for all API calls in production
9. **Implement proper error messages** for users
10. **Track user progress** locally for offline support

---

## Testing Checklist

- [ ] User can register
- [ ] User can login
- [ ] User can view GAT category
- [ ] User can view GAT exams
- [ ] User can view exam details
- [ ] User can view exam questions
- [ ] User can start exam attempt
- [ ] User can submit answers
- [ ] User can complete exam
- [ ] User can view results
- [ ] User can view payment plans
- [ ] User can view payment accounts
- [ ] User can submit payment proof
- [ ] User can view payment history
- [ ] User can view performance stats
- [ ] Error handling works correctly
- [ ] Authentication works correctly

---

## Support

For any issues or questions regarding the GAT Exam API, contact the backend development team.
