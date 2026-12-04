# Real Exam System - Backend Audit Report

## Executive Summary

The Ofijan backend already has a **sophisticated, production-ready Real Exam system** implemented. The one-attempt policy, anti-cheating measures, full-screen support, and secure attempt lifecycle are already in place. The primary remaining work is **frontend integration** to leverage these existing backend capabilities.

## Phase 1: Audit Results

### 1.1 Exam Category Identification

**Location**: `app/Services/RealExam/RealExamService.php:27-30`

```php
public static function isRealExam(Exam $exam): bool
{
    return (string) $exam->category?->slug === 'real-exam' || (bool) $exam->category?->is_real_exam;
}
```

**Detection Method**:
- Category slug: `'real-exam'`
- OR category flag: `is_real_exam = true`
- No hardcoded category IDs used

**Database Schema**:
- `exam_categories` table has `slug` and `is_real_exam` fields
- Exams belong to categories via `category_id` foreign key

### 1.2 Existing Real Exam Lifecycle

#### Complete Lifecycle Trace

**A. Category Identification & Assignment**
- File: `app/Services/RealExam/RealExamService.php:27-30`
- Exams marked as Real Exam via category slug or flag
- Settings stored in `exams.real_exam_settings` JSON column

**B. Exam Creation & Eligibility**
- File: `app/Services/RealExam/RealExamService.php:37-69` (`preflight()` method)
- Checks:
  - Exam is Real Exam category
  - Exam is active (`is_active = true`)
  - Department eligibility (exam department matches student department)
  - Active window: `active_from` and `active_until` timestamps
  - Password verification (if required)

**C. Student Authentication & Authorization**
- Middleware: `auth:sanctum` and `role:student` on route group
- File: `app/Http/Controllers/Api/V1/Exam/RealExamAttemptController.php:319-327` (`authorizeAttempt()`)
- Ownership check: `attempt->user_id === auth()->id`
- Returns 404 (not 403) for unauthorized - security by obscurity

**D. Starting an Exam Attempt**
- File: `app/Services/RealExam/RealExamService.php:78-151` (`start()` method)
- Transaction-safe with row locking on exam table
- Resume-first: Active session resumes, never counts against limit
- One-attempt enforcement: Counts `active`, `submitted`, `completed`, `graded` attempts
- Checks against `attempt_limit` from settings (default: 1)
- Prevents concurrent start requests via `lockForUpdate()`
- Creates attempt with:
  - `source = 'real_exam'`
  - `attempt_status = 'active'`
  - `status = 'started'`
  - `attempt_number` (incremental)
  - `start_time`, `expires_at`
  - `session_token_hash` (opaque token, hash stored)
  - `question_order` (stable per-attempt ordering)

**E. Attempt/Session Creation & Persistence**
- Table: `exam_attempts`
- Key fields:
  - `id`, `user_id`, `exam_id`
  - `attempt_status`: 'active', 'submitted', 'completed', 'graded', 'locked'
  - `status`: 'started', 'completed'
  - `source`: 'real_exam'
  - `attempt_number`
  - `start_time`, `end_time`, `completed_at`, `expires_at`
  - `last_activity_at`
  - `session_token_hash`
  - `question_order` (JSON array)
  - `violation_score`
  - `time_expired`
  - `auto_submitted_at`

**F. Question Retrieval**
- File: `app/Http/Controllers/Api/V1/Exam/RealExamAttemptController.php:115-161` (`questions()` method)
- Uses persisted `question_order` from attempt
- Never exposes:
  - `is_correct` field
  - Correct answer IDs
  - Explanations
- Returns:
  - Question text
  - Question type
  - Points
  - Options (without correctness flags)

**G. Answer Submission**
- File: `app/Services/RealExam/RealExamService.php:220-287` (`saveAnswer()` method)
- Idempotent upsert (network retries safe)
- Validates:
  - Ownership
  - Attempt is active
  - Time not expired
  - Question belongs to exam
  - Option belongs to question
- Transaction-safe with attempt row locking
- Updates `last_activity_at`

**H. Timer & Expiration**
- Authoritative on backend: `expires_at` field
- Server time returned in responses
- File: `app/Services/RealExam/RealExamService.php:345-363` (`finalizeExpired()`)
- Auto-finalization on expiry:
  - Grades answers via `ExamSubmissionService`
  - Sets `attempt_status = 'submitted'`
  - Sets `time_expired = true`
  - Logs `TIME_EXPIRED` and `AUTO_SUBMITTED` events

**I. Finishing & Grading**
- File: `app/Services/RealExam/RealExamService.php:293-328` (`submit()` method)
- Transaction-safe with attempt row locking
- Idempotent: Returns snapshot if already submitted
- Uses existing `ExamSubmissionService` for grading
- Sets:
  - `attempt_status = 'submitted'`
  - `status = 'completed'`
  - `end_time`, `completed_at`
  - `auto_submitted_at` if auto-submitted
  - `time_expired` if expired
- Logs `EXAM_SUBMITTED` event

**J. Score Storage & Attempt History**
- Table: `exam_attempts`
- Fields: `score`, `passed`, `pass_mark`, `correct_answers`, `wrong_answers`, `skipped_answers`
- `passed` calculated via `ExamAttempt.getEffectivePassed()`
- Attempt history queryable via `exam_attempts` table with `user_id` and `exam_id`

**K. Reconnecting After Refresh/Network Interruption**
- File: `app/Services/RealExam/RealExamService.php:185-215` (`resume()` method)
- Validates ownership and liveness
- Does NOT reset timer (`expires_at` unchanged)
- Updates `last_activity_at`
- Returns attempt snapshot with remaining time
- Resumes existing session; never creates new attempt

**L. Anti-Cheating Features**
- File: `app/Support\RealExamEventTypes.php`
- Event catalog with severity and violation weights:
  - `FULLSCREEN_EXITED` (weight: 1)
  - `TAB_SWITCH` (weight: 1)
  - `COPY_ATTEMPT`, `PASTE_ATTEMPT` (weight: 1)
  - `SCREENSHOT_ATTEMPT` (weight: 2)
  - `MULTIPLE_TAB_DETECTED` (weight: 3)
  - `SESSION_DUPLICATION` (weight: 5)
  - And more (see full catalog)
- File: `app/Services/RealExam/RealExamService.php:434-493` (`recordEvent()` method)
- Configurable violation threshold (default: 10)
- Auto-submit on threshold reached
- Escalation system:
  - Warn at configurable threshold (default: 3)
  - Lock at configurable threshold (default: 5) when auto-submit disabled
  - Re-auth to unlock locked attempts
- Event audit trail in `exam_attempt_events` table

**M. API Routes**
- File: `routes/api/v1/exam.php`
- Endpoints:
  - `POST /real-exams/{exam}/verify-password` - Preflight check
  - `POST /real-exams/{exam}/start` - Start or resume attempt
  - `GET /real-exam-attempts/{attempt}` - Attempt snapshot
  - `GET /real-exam-attempts/{attempt}/questions` - Questions in order
  - `POST /real-exam-attempts/{attempt}/answers` - Save answer
  - `POST /real-exam-attempts/{attempt}/heartbeat` - Update activity
  - `POST /real-exam-attempts/{attempt}/events` - Report anti-cheating event
  - `POST /real-exam-attempts/{attempt}/reauthorize` - Unlock locked attempt
  - `POST /real-exam-attempts/{attempt}/submit` - Final submission

**N. Controllers**
- File: `app/Http/Controllers/Api/V1/Exam/RealExamAttemptController.php`
- Controller: `RealExamAttemptController`
- Extends `BaseController`
- All methods use `authorizeAttempt()` for ownership check

**O. Services**
- `RealExamService` - Attempt lifecycle, event recording
- `RealExamSettings` - Settings accessor with validation
- `RealExamPasswordService` - Password verification
- `ExamSubmissionService` - Grading (reused from existing system)

**P. Middleware**
- `auth:sanctum` - API authentication
- `role:student` - Role-based access
- Route middleware applied in `routes/api/v1/exam.php`

**Q. Database Migrations**
- Existing schema used:
  - `exam_attempts` - Attempt records
  - `student_answers` - Answer records
  - `exam_attempt_events` - Event audit trail
  - `exams` - Exam with `real_exam_settings` JSON column
  - `exam_categories` - Category with `is_real_exam` flag
- No new migrations required for current implementation

**R. Frontend Consumers**
- Existing secure exam page: `src/app/(cms)/student/exams/secure-exam/[examId]/page.tsx`
- Uses API endpoints from `src/lib/api.ts`
- Currently has basic timer and question rendering
- Missing: Full-screen API integration, event reporting, popup, status labels

### 1.3 Existing API Endpoints & Response Formats

#### POST /api/v1/real-exams/{exam}/verify-password

**Request**:
```json
{
  "password": "exam123"
}
```

**Success Response (200)**:
```json
{
  "success": true,
  "message": "Password verified.",
  "data": {
    "exam_id": 1,
    "attempt_limit": 1,
    "settings": {
      "fullscreen_required": true,
      "tab_switch_detection": true,
      "copy_paste_detection": true,
      "right_click_detection": true,
      "multiple_tab_detection": true,
      "network_disconnect_policy": "resume",
      "result_visibility": "score_only",
      "escalation_warn_at": 3,
      "escalation_lock_at": 5,
      "watermark_enabled": true,
      "watermark_text": "OFIJAN PROTECTED EXAM"
    }
  }
}
```

**Error Responses**:
- 403: Exam not active, not eligible, window closed
- 422: Incorrect password
- 404: Not a Real Exam

#### POST /api/v1/real-exams/{exam}/start

**Request**:
```json
{
  "password": "exam123"
}
```

**Success Response (200)**:
```json
{
  "success": true,
  "message": "Exam started.",
  "data": {
    "attempt_id": 123,
    "session_token": "a1b2c3d4...",
    "attempt_number": 1,
    "started_at": "2026-10-10T10:00:00Z",
    "expires_at": "2026-10-10T11:00:00Z",
    "remaining_seconds": 3600,
    "total_questions": 50,
    "settings": {
      "fullscreen_required": true,
      "tab_switch_detection": true,
      "copy_paste_detection": true,
      "right_click_detection": true,
      "multiple_tab_detection": true,
      "network_disconnect_policy": "resume",
      "result_visibility": "score_only",
      "escalation_warn_at": 3,
      "escalation_lock_at": 5,
      "watermark_enabled": true,
      "watermark_text": "OFIJAN PROTECTED EXAM"
    }
  }
}
```

**Resume Response (409 → 200)**:
```json
{
  "success": true,
  "message": "Existing attempt resumed.",
  "data": {
    "attempt_id": 123,
    "attempt_number": 1,
    "started_at": "2026-10-10T10:00:00Z",
    "expires_at": "2026-10-10T11:00:00Z",
    "remaining_seconds": 1800,
    "total_questions": 50,
    "settings": { ... }
  }
}
```

**Error Responses**:
- 403: Attempt limit reached
- 409: Active session exists (auto-resumes)
- 422: Preflight failed

#### GET /api/v1/real-exam-attempts/{attempt}

**Success Response (200)**:
```json
{
  "success": true,
  "data": {
    "attempt_id": 123,
    "exam_id": 1,
    "attempt_number": 1,
    "status": "active",
    "started_at": "2026-10-10T10:00:00Z",
    "expires_at": "2026-10-10T11:00:00Z",
    "server_time": "2026-10-10T10:30:00Z",
    "remaining_seconds": 1800,
    "total_questions": 50,
    "answered_count": 25,
    "question_order": [45, 12, 33, ...],
    "violation_score": 2,
    "violation_threshold": 10,
    "auto_submitted_at": null,
    "score": null,
    "passed": null,
    "settings": { ... }
  }
}
```

#### GET /api/v1/real-exam-attempts/{attempt}/questions

**Success Response (200)**:
```json
{
  "success": true,
  "data": {
    "exam_id": 1,
    "attempt_id": 123,
    "questions": [
      {
        "id": 45,
        "order_number": 1,
        "question_text": "What is 2+2?",
        "question_type": "multiple_choice",
        "points": 1,
        "options": [
          { "id": 1, "option_text": "3" },
          { "id": 2, "option_text": "4" },
          { "id": 3, "option_text": "5" }
        ]
      }
    ]
  }
}
```

**Note**: No `is_correct` or correct answer exposed.

#### POST /api/v1/real-exam-attempts/{attempt}/answers

**Request**:
```json
{
  "question_id": 45,
  "option_id": 2,
  "answer_text": null
}
```

**Success Response (200)**:
```json
{
  "success": true,
  "message": "Answer saved.",
  "data": {
    "saved": true,
    "question_id": 45
  }
}
```

#### POST /api/v1/real-exam-attempts/{attempt}/heartbeat

**Success Response (200)**:
```json
{
  "success": true,
  "data": {
    "attempt_id": 123,
    "server_time": "2026-10-10T10:30:00Z",
    "expires_at": "2026-10-10T11:00:00Z",
    "remaining_seconds": 1800,
    "status": "active"
  }
}
```

#### POST /api/v1/real-exam-attempts/{attempt}/events

**Request**:
```json
{
  "event_type": "TAB_SWITCH",
  "metadata": {
    "from_tab": "exam",
    "to_tab": "other"
  }
}
```

**Success Response (200)**:
```json
{
  "success": true,
  "message": "Event recorded.",
  "data": {
    "recorded": true,
    "event_type": "TAB_SWITCH",
    "severity": "medium",
    "violation_score": 3,
    "auto_submitted": false
  }
}
```

#### POST /api/v1/real-exam-attempts/{attempt}/submit

**Success Response (200)**:
```json
{
  "success": true,
  "message": "Exam submitted.",
  "data": {
    "already_submitted": true,
    "attempt_id": 123,
    "score": 85.5,
    "passed": true,
    "pass_mark": 50,
    "submitted_at": "2026-10-10T10:55:00Z",
    "auto_submitted": false,
    "result_visibility": "score_only"
  }
}
```

### 1.4 Current Attempt Lifecycle & Database Schema

#### Attempt State Machine

```
[Preflight] → [Active] → [Submitted/Completed]
                ↓          ↓
            [Locked]    [Expired]
                ↓
            [Reauthorized] → [Active]
```

**States**:
- `active`: Attempt in progress, can answer questions
- `submitted`: Attempt submitted, graded
- `completed`: Final status after grading
- `graded`: Alternative final status
- `locked`: Escalation lock, requires re-auth
- `expired`: Time expired, auto-submitted

#### Database Schema

**exam_attempts**:
```sql
id (PK)
user_id (FK → users)
exam_id (FK → exams)
mode
source (e.g., 'real_exam')
exam_mode_id
attempt_number
status ('started', 'completed')
attempt_status ('active', 'submitted', 'completed', 'graded', 'locked')
total_questions
start_time
end_time
completed_at
expires_at
last_activity_at
session_token_hash
question_order (JSON)
score
correct_answers
wrong_answers
skipped_answers
time_taken
pass_mark
passed
time_expired
auto_submitted_at
violation_score
```

**student_answers**:
```sql
id (PK)
attempt_id (FK → exam_attempts)
question_id (FK → questions)
selected_option_id (FK → question_options)
answer_text
is_correct
points
answered_at
question_snapshot (JSON)
```

**exam_attempt_events**:
```sql
id (PK)
attempt_id (FK → exam_attempts)
exam_id (FK → exams)
user_id (FK → users)
event_type
severity
violation_weight
metadata (JSON)
ip_address
user_agent
occurred_at
```

**exams**:
```sql
id (PK)
...
category_id (FK → exam_categories)
real_exam_settings (JSON)
...
```

**exam_categories**:
```sql
id (PK)
category_name
slug
is_real_exam (boolean)
...
```

### 1.5 Existing Security Weaknesses

**Minor / Expected Limitations**:
1. Browser cannot prevent all cheating (screenshots, external devices, OS shortcuts)
2. Fullscreen API can be exited by user
3. Network interruption policy is configurable (resume vs submit)
4. Client-side event detection can be bypassed by technical users
5. Session token stored in frontend (but hash stored server-side)

**No Critical Weaknesses Found**:
- Backend is authoritative for all scoring and timing
- Ownership checks enforced on all endpoints
- Answer keys not exposed during active attempts
- Transaction-safe attempt creation prevents race conditions
- Idempotent submission prevents duplicate grading
- Security by obscurity on attempt IDs (404, not 403)

### 1.6 Components That Can Be Reused

**Fully Reusable**:
- ✅ One-attempt policy enforcement
- ✅ Attempt state machine
- ✅ Timer and expiration handling
- ✅ Grading via `ExamSubmissionService`
- ✅ Answer validation and storage
- ✅ Anti-cheating event system
- ✅ Escalation system (warn, lock, re-auth)
- ✅ Violation scoring and thresholds
- ✅ Stable question ordering
- ✅ Session token system
- ✅ Transaction safety
- ✅ Idempotent operations
- ✅ Ownership authorization
- ✅ Event audit trail

**Requires Frontend Integration**:
- ⚠️ Full-screen API (backend ready, frontend needs implementation)
- ⚠️ Event reporting (backend ready, frontend needs implementation)
- ⚠️ Popup/modal for eligible exams (frontend needed)
- ⚠️ Status labels on dashboard (frontend needed)
- ⚠️ Heartbeat/activity updates (backend ready, frontend needs implementation)
- ⚠️ Re-auth UI for locked attempts (frontend needed)

### 1.7 Required Changes

**Backend**: NONE - System is already production-ready

**Database**: NONE - Schema already supports all features

**Frontend**: REQUIRED - Needs integration work:
1. Dashboard popup for eligible Real Exams
2. Status labels showing attempt history
3. Full-screen mode integration
4. Anti-cheating event detection and reporting
5. Heartbeat/keep-alive implementation
6. Re-authentication UI for locked attempts
7. Watermark display (if enabled)
8. Warning/toast for violation events
9. Timer synchronization with server time

## Phase 2 Assessment: One-Attempt Policy

**Status**: ✅ ALREADY IMPLEMENTED

**Implementation Location**: `app/Services/RealExam/RealExamService.php:78-151`

**How It Works**:
1. Transaction-safe with `lockForUpdate()` on exam row
2. Counts existing attempts: `active`, `submitted`, `completed`, `graded`
3. Compares against `attempt_limit` from settings (default: 1)
4. Returns 403 with message if limit reached
5. Resume-first: Active session resumes, never counts against limit
6. Prevents concurrent start requests via row locking

**Test Coverage Needed**:
- Verify limit enforcement
- Verify resume behavior
- Verify concurrent request handling
- Verify 403 response on limit reached

## Summary

The backend Real Exam system is **already comprehensive and production-ready**. All core requirements from the specification are already implemented:

- ✅ One-attempt policy with configurable limit
- ✅ Transaction-safe attempt creation
- ✅ Resume on refresh without consuming attempts
- ✅ Server-authoritative timer and expiration
- ✅ Secure question delivery (no answer keys exposed)
- ✅ Anti-cheating event system with configurable thresholds
- ✅ Escalation system (warn, lock, re-auth)
- ✅ Auto-submit on threshold or expiry
- ✅ Event audit trail
- ✅ Ownership authorization
- ✅ Stable question ordering
- ✅ Idempotent operations

**Primary Work Remaining**: Frontend integration to leverage these existing backend capabilities.
