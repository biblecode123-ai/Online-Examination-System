# Audit — Teacher-Controlled Real Examination System

Scope: `ofijan-backend` (Laravel API) and `ofijan-cms` (Next.js teacher dashboard).
Date: 2026-10-18. Method: full source audit of routes, controllers, services, models,
migrations, tests, and CMS pages. No production data was modified.

---

## 1. How Real Exam is represented (verified)

| Concern | Location | Finding |
|---|---|---|
| Category identity | `exam_categories.slug = 'real-exam'` or `is_real_exam` flag | `RealExamService::isRealExam()` (`app/Services/RealExam/RealExamService.php:27`) resolves by slug/flag, never by hardcoded ID. |
| Password | `exams.exam_password_hash` (one-way bcrypt) | `RealExamPasswordService` verifies hash, transparently upgrades legacy plaintext `exams.password`, and `setPassword()` writes only the hash. `exams.password`/`exam_password_hash` are `$hidden` on the model. |
| Per-exam config | `exams.real_exam_settings` (JSON) | `RealExamSettings` — attempt limit, violation thresholds, escalation, watermark, result visibility. Validated/sanitized on write. |
| Attempt session | `exam_attempts` (`attempt_number`, `session_token_hash`, `last_activity_at`, `violation_score`, `auto_submitted_at`, `question_order`, `expires_at`, `attempt_status`) | Migration `2026_09_12_000001_add_real_exam_foundation.php`; timer is server-authoritative (`getExpiresAtFor()` on the Exam model). |
| Anti-cheat trail | `exam_attempt_events` table | Weighted events, warn→lock escalation, re-auth unlock (`RealExamEscalationTest`). |
| Attempt engine | `RealExamService` + `RealExamAttemptController` | start/resume (idempotent), questions (stable per-attempt order, no keys), answers (idempotent upsert), heartbeat, events, reauthorize, submit; expired attempts finalized by expiry check on access + `QuizExpireAttempts` command. |
| Student assignment (teacher API) | `exam_students` (`exam_id`,`student_id`,`assigned_by`,`is_active`, unique pair) | Written by `TeacherExamAssignmentController`; scoped by `teacher_students` roster. |
| Student assignment (catalogue) | `audience='specific'` + `audience_assignments` (morph) | Used by `EntitlementService::applyAudienceFilter()` for `/v1/exams` visibility. **Not connected to `exam_students`** (gap §4.3). |
| Department scope | `exams.department_id` + `CheckDepartmentAccess` middleware | Students must have a department; department-bound content requires a match. |
| Availability window | `exams.active_from` / `active_until` | Enforced in `RealExamService::preflight()`. |

**There is no exam-level lifecycle state machine.** Attempts have statuses
(`started/in_progress/completed/…`) but the exam itself only has `is_active`.
No `started_at`, no Draft/Ready/Started/Completed, no teacher "open the exam" action.

## 2. Existing teacher surface (backend)

Legacy group in `routes/api/legacy.php` (`roles:admin,student,teacher` — see §4.1):

- `TeacherExamController` — CRUD scoped by `created_by`; inline question creation; `getTopics/getCategories`.
- `TeacherStudentController` — roster (`teacher_students`), single registration, **CSV/JSON** import (no Excel, no template, no preview, no department, default password `'password123'`).
- `TeacherExamAssignmentController` — assign/unassign/list via `exam_students`, roster-scoped.
- `TeacherResultsController` — exam results, per-student result, pending students, dashboard.

Versioned staff routes (`routes/api/v1/exam.php:59`, `roles:admin,encoder,teacher`):
generic `ExamController` CRUD incl. `PATCH /exams/{id}/settings` (writes `real_exam_settings`).

## 3. Existing CMS surface (`ofijan-cms`, Next.js App Router)

`src/app/(cms)/teacher/` — dashboard, exams (list/create/detail/questions/assign),
students (+ `students/import` — CSV/JSON only), results, question-stats, topics, study plans.
API client: `src/lib/api.ts` (`teacherApi`, client-side `/api/v1` proxy, direct server-side calls).
`REAL_EXAM_IMPLEMENTATION_SUMMARY.md` documents the student-facing Real Exam engine as
complete; the teacher lifecycle/authorization layer described here is the missing part.

## 4. Gaps and defects (evidence)

### 4.1 Security
1. **Students can call every `/teacher/*` endpoint** — the routes sit inside a
   `roles:admin,student,teacher` group (`legacy.php`). Controllers scope by
   `created_by`, but a *student* can create exams, import student accounts
   (privilege escalation), and read the question bank with answer keys via
   `teacher/topics/{id}/questions` (`TeacherExamController::getTopicQuestions` returns
   `options` incl. `is_correct`).
2. **Exam password stored in plaintext** — `TeacherExamController::store/update` write
   `password` directly instead of `exam_password_hash` via `RealExamPasswordService`.
3. **No assignment requirement when starting** — `RealExamService::preflight()` checks
   is_active/department/window but never `exam_students`/`audience_assignments`; any
   authenticated student who knows the exam id + password may start (spec §6 violated
   for the teacher-controlled workflow).
4. **Import hardcodes `'password123'`** as the default student password; no
   first-login reset, no one-time credential delivery.

### 4.2 Lifecycle
5. No Draft/Ready/Started/Completed states, no `started_at`/`started_by`, no teacher
   start action, no Ready validation (questions/duration/password/assignments), no
   revert-to-draft, no completion/finalization step, no lock-after-start on
   questions/duration/assignments, no ongoing-attempt monitoring endpoint.

### 4.3 Catalogue integration
6. `exam_students` (teacher API) and `audience_assignments` (catalogue entitlement)
   are disjoint — teacher-assigned students do not gain catalogue visibility unless
   the exam happens to be `audience=public/premium` and `is_active=1`.
7. "Ready = visible but not startable" is impossible today: `ExamController::index`
   applies `active()` (`is_active=1`) to non-staff, hiding any not-yet-started exam.

### 4.4 Correctness defects (pre-existing)
8. `TeacherResultsController::getStudentResult()` and `getPendingStudents()` filter
   attempts by `student_id`; the column is `user_id` (`getStudentAllResults()` uses it
   correctly) → these endpoints never find attempts.
9. Pass rate in results hardcodes `score >= 50` instead of the exam's
   `passing_percentage`.
10. `TeacherExamController::getTopicQuestions()` uses `Validator` without importing it
    → 500 on that endpoint.
11. `tests/Feature/RealExamEscalationTest` fixtures predate the department gate
    (`CheckDepartmentAccess` → 403 DEPARTMENT_REQUIRED for department-less students);
    7/8 tests fail against current behavior. Fixtures, not the gate, are wrong.

### 4.5 Import (spec §5)
12. CSV/JSON only — no Excel template, no preview/validate step, no row-level confirm,
    no import report persistence, no department validation, no chunked transactions,
    no import limits, no authorization beyond route role (which includes students §4.1).

## 5. Agreed design (implementation plan)

**Principle:** teacher-managed Real Exams are marked by a non-null `lifecycle_status`.
Legacy exams (lifecycle NULL) keep their current behavior untouched — nothing breaks.

### 5.1 Data model (one additive migration)
`exams`: `lifecycle_status` (nullable enum-ish string: draft|ready|started|completed,
indexed), `started_at`, `completed_at`, `started_by` (FK users, nullable).
Backfill: real-exam-category exams with `is_active=1` → `started`, else `draft`
(preserves live behavior); all other categories → NULL (not governed).

### 5.2 Lifecycle rules (`App\Support\ExamLifecycle`)
draft → ready → started → completed; ready → draft (only when no attempt exists).
- **ready** requires: ≥1 question, duration > 0, password hash set, ≥1 assigned student.
- **start** records `started_at/started_by`, sets `is_active=true` (existing gates work).
- **complete** finalizes ongoing attempts via the existing submission path, sets
  `completed_at`, `active_until=now()`, `is_active=false` (no new attempts).
- While `started`/`completed`: questions, duration, assignments, and password are
  immutable via the teacher API (409), matching §7/§9. No mass assignment of lifecycle.

### 5.3 Student gating (teacher-managed real exams only)
`RealExamService::preflight/start`: lifecycle must be `started`; user must hold an
active `exam_students` row (or `audience_assignments` row / staff). Draft → hidden/404-ish, Ready → 403 "not started", Completed → 403 "closed".
`ExamController::index/show`: non-staff additionally see lifecycle ready/started
exams assigned to them (Ready visible, not startable).

### 5.4 Assignment = one concept
Teacher assign/unassign writes `exam_students` **and** mirrors into
`audience_assignments` (+ `audience='specific'`), reusing `EntitlementService`.

### 5.5 Endpoints (new, versioned, `roles:admin,teacher`)
`routes/api/v1/teacher.php`:
- `GET/POST /api/v1/teacher/real-exams`, `GET/PATCH /teacher/real-exams/{id}`
- `POST /teacher/real-exams/{id}/ready | /start | /complete | /revert-to-draft`
- `POST /teacher/real-exams/{id}/password` (set/reset, pre-start only)
- `GET /teacher/real-exams/{id}/attempts` (monitoring: ongoing + completed)
- `GET/POST /teacher/real-exams/{id}/students`, `DELETE …/students/{studentId}`
- `GET /teacher/students/import-template` (XLSX), `POST /teacher/students/import/preview`
  (XLSX/CSV → row validation, one-time generated credentials), `POST /teacher/students/import/confirm`
  (chunked transactions → report), `GET /teacher/students/import/report/{token}`
Legacy `/teacher/*` group is re-authorized to `roles:admin,teacher`.

### 5.6 Import spec
Template columns: `full_name`, `department`, `email`, `phone` (optional). Emails must
be unique in-file and against `users`; department resolved by name against
`departments`. Generated password: strong random, returned **once** at preview/confirm,
stored only as bcrypt hash, `must_change_password=true`. Limits: 500 rows, 1 MB,
throttled. Parsing/generation via `openspout/openspout` (ext-zip present).

### 5.7 CMS changes
`lib/api.ts` teacherApi gains the endpoints above; teacher exam create page becomes a
Real Exam form (department, duration, password, question-bank picker); exam detail
page gains lifecycle actions with confirmation, password reset, assigned-student
count, and attempt monitoring; import page becomes template → upload → preview →
confirm → report.

### 5.8 Tests (acceptance §13)
`TeacherRealExamWorkflowTest` (criteria 1–3, 6–9, 12–17, 19–20), 
`TeacherStudentImportTest` (criteria 4–5), plus fixture repair of
`RealExamEscalationTest` (department on fixtures). Run mode:
`BI_SKIP_MIGRATE=1 DB_DATABASE=ofijan_audit_test vendor/bin/phpunit -c phpunit.mysql.xml`.

## 6. Risks / manual configuration
- Production deploy order: `composer install` (openspout) → `php artisan migrate`
  (additive, backfills live real exams as `started`) → no frontend breakage expected
  (lifecycle NULL for non-real categories; student API contract unchanged except the
  added Ready-visibility branch and teacher-managed gating).
- `phpunit.mysql.xml` targets `ofijandb` (stale old-schema DB); local runs override
  with `DB_DATABASE=ofijan_audit_test` + `BI_SKIP_MIGRATE=1`.
- CMS build (`next build`) must be verified after page changes.
