# QUIZ_AUDIT.md — Ofijan Quiz Feature (Cross-Repository)

Phase 0 evidence-based audit of the Quiz feature across `ofijan-backend`,
`ofijan-cms`, `ofijan-new-front`. No code was modified during this audit.

## Architecture verdict

The backend implementation is **correct and mature** — Quiz is an Exam Category
(slug `quiz`, `ExamCategory::QUIZ_SLUG`), reusing Exam → Questions →
QuestionOptions → ExamAttempt/StudentAnswer with one authoritative pipeline
(`QuizService`). Server is authoritative for scoring, timing, availability,
XP, streak, milestones, and league points. The defects are concentrated in the
**frontend** (broken premium filter, dead-field contract, wrong join/leave
routes, no pagination, duplicate requests) and the **CMS** (heuristic category
matching, no league/availability management). Fixes are targeted; no rebuild.

## Dependency map

```
ExamCategory(slug='quiz') → Exam(league_id, active_from/until, audience)
  → exam_questions pivot → questions → question_options
  → ExamAttempt(status, start_time, expires_at) → student_answers
  → xp_awards (idempotency_key ledger) → streaks / streak_milestones
  → league_memberships → league_leaderboards (per-period rows + ranks)
Frontend /quizzes → quizEngineApi.list() → GET /api/v1/quizzes (|/quizzes/public)
  → start via standard exam flow (gaming mode) → result → /attempts/{id}/result
CMS /admin/quizzes → examApi.getByCategory(quizCategoryId); /admin/leagues,
  /admin/streak-milestones → quiz-engine/admin/* aliases
```

## API map (student surface)

| Endpoint | Auth | Notes |
|---|---|---|
| GET /api/v1/quizzes | sanctum | quiz-category, paginated (default 20), audience-filtered, my_attempt |
| GET /api/v1/quizzes/public | none | same, null-user safe |
| GET /api/v1/quizzes/{id} | sanctum | detail + availability + my_attempt |
| POST /api/v1/quizzes/{id}/start | sanctum | resume-or-create, advisory lock, 422 codes |
| GET/POST /quizzes/attempts/{id}(/submit) | sanctum | owner-checked; auto-finalizes on expiry |
| GET /quizzes/attempts/{id}/result | sanctum | owner-checked; review incl. answer key POST-only |
| GET /quizzes/leaderboard/xp, /my/streak, /my/xp-history, /my/xp-rank | sanctum | |
| GET /leagues, /leagues/{id}, /leagues/{id}/leaderboard, POST /leagues/{id}/join | sanctum | **no student leave endpoint** |
| POST /api/v1/quiz-engine/start (startExamAttempt) | sanctum | the actual entry point the frontend uses (gaming mode) |

## Database map

exams (league_id, active_from, active_until, audience, is_active) ·
exam_categories (slug 'quiz') · exam_questions · questions · question_options ·
exam_attempts (unique `exam_attempts_single_quiz_attempt_unique` on live quiz
attempts) · student_answers · xp_awards (unique idempotency_key) · streaks ·
streak_milestones · leagues · league_memberships · league_leaderboards
(unique league+user+period+period_start).

## Findings

### F1 — HIGH · frontend hides every quiz from everyone
`ofijan-new-front/src/app/quizzes/page.tsx` (loadQuizzes, ~line 47-58).
Non-premium filter's callback `return false` unconditionally → 0 quizzes for
non-premium users AND guests. The backend exempted quiz-gaming from the
premium gate (`65ea208`, QuizGamingModeFlowTest). Expected: render what the
backend authorizes; no client-side entitlement filter. Severity: HIGH (page
is effectively dead).

### F2 — HIGH · league join/leave calls wrong endpoints
`apiClient.ts` joinLeague → `POST /leagues/{id}/participants` (admin-only,
student gets 403) and leaveLeague → `DELETE /leagues/{id}/participants/me`
(no such student route). Backend route is `POST /leagues/{id}/join`
(LeagueController::join). Also no student "leave" exists at all. Severity: HIGH
(leagues page cannot function for students).

### F3 — MEDIUM · frontend consumes fields the backend never sends
`QuizEngineQuiz` fields `remaining_availability`, `expires_at` (as seconds/
epoch), `is_exam_table` are never produced by /quizzes. Availability comes from
`availability: 'upcoming'|'active'|'expired'` + active_from/active_until.
Result: countdown UI misfires ("expired"/"Window closed" states decided from
nulls). Severity: MEDIUM.

### F4 — MEDIUM · stats endpoint mismatch
`stats()` calls `/student/performance/overview` with a shape
(quizzes_completed/questions_answered/…) — different from what the quiz page
renders (best_streak etc.). Gated on `stats !== null`, so it degrades, but it's
a phantom contract. Severity: LOW-MEDIUM.

### F5 — MEDIUM · no backend pagination consumed
`quizEngineApi.list()` takes page 1 of 20 silently, no page controls, and
mixes three endpoints. Backend already paginates (page/per_page/total/
current_page/last_page). Severity: MEDIUM.

### F6 — MEDIUM · duplicate / unnecessary requests
For a guest: GET /quizzes (401-ish or empty), then /quizzes/public, and
detail page runs the whole list() again (3 requests) to find one quiz.
`quizEngineApi.me()` → `/quizzes/my/xp-rank` doesn't return xp_earned_today /
my_league / streak fields the page renders (phantom #4 cousin). Severity:
MEDIUM.

### F7 — MEDIUM · CMS quiz identification by name heuristics
`admin/quizzes/page.tsx` matches categories by name/slug containing
quiz/challenge/daily/weekly + `is_daily_quiz` flag → can misclassify and
contradicts the single authoritative slug. Severity: MEDIUM.

### F8 — MEDIUM · CMS cannot attach a league or availability to a quiz
No league_id or active_from/active_until field exists anywhere in the CMS
exams UI (grep: 0 hits); backend Exam.league_id is nullable so quizzes can be
created league-less. League management exists only as a standalone CRUD.
Severity: MEDIUM (product decision needed: enforce exactly-one league at
create, or keep optional and expose it in CMS).

### F9 — LOW · guests hit authed endpoint first
`list()` calls `/quizzes` (auth) first even when logged out → 401 noise before
public fallback. Severity: LOW.

### F10 — INFO · answer-key exposure is correctly scoped
questionsPayload (pre-start) excludes is_correct/explanation; review with
answer key only in result of completed attempts. No fix needed — add a
regression test to pin it.

### Backend verified-clean items
Category-driven identification (QUIZ_SLUG + isQuiz()); availability windows
enforced in canStart() with 422 codes; one-attempt via advisory lock +
transaction + DB unique index (isDuplicateAttempt backstop); server timer
(expires_at persisted at start; hasTimeExpired; quiz:expire-attempts every 5
min; late submit of abandoned attempt rejected; expired live attempt
auto-finalizes with auto flag); scoring via ExamSubmissionService (same
pipeline as all exams) + points recomputed from student_answers; XP ledger
idempotent per question + milestone per cycle; league contribution only for
active members with atomic upsert + rank recalc; general/league leaderboards
server-computed with dense-rank ties; CMS admin CRUD via quiz-engine aliases;
premium enforced backend-side via EntitlementService (with the product-level
quiz-gaming exemption); scheduler registered for quiz:expire-attempts
(everyFiveMinutes) and quiz:leaderboards (daily).

## Fix plan (in order)

1. F1: remove client-side premium filter in /quizzes/page.tsx; show backend
   list; premium errors surface on start (backend authoritative).
2. F2: joinLeague → POST /leagues/{id}/join; add backend student leave
   endpoint (DELETE /leagues/{id}/leave) + wire leaveLeague.
3. F3: map availability from `availability`/`active_from`/`active_until`
   into the client shape; compute remaining from active_until server time.
4. F5+F6+F9: list() uses /quizzes when logged in else /quizzes/public first;
   accept + expose pagination envelope; detail page fetches
   GET /quizzes/{id} directly (auth) with public fallback.
5. F4: point stats at a real contract (performance/overview field mapping) or
   drop the strip; keep gated rendering.
6. F7: CMS /admin/quizzes filters by category slug === 'quiz' (via
   QUIZ_SLUG-like constant from categoryApi data), drop name heuristics.
7. F8: add League + availability window fields to the CMS exam dialog when
   category=quiz (list from admin/leagues), respecting backend validation.
8. Tests: backend — student league leave, quiz list pagination envelope,
   guest public list, answer-key leakage pin, one-attempt concurrency pin
   (already partially covered), expire command. Frontend — page renders
   backend list for guest+premium+free; no premium filter.

## Test matrix (executed after fixes)

See QUIZ_E2E_RESULTS.md companion.
