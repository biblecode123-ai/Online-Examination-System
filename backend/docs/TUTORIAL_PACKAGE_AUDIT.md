# Tutorial Package — Cross-Repository Audit (Phase 1)

Date: 2026-09-09 · Repos: `ofijan-backend`, `ofijan-cms`, `ofijan-new-front`

## Verdict

The `tutorial` concept **already exists** across the stack. This feature is a
**plan seed + eligibility gate + department-scoped endpoints + CMS view +
package UI**. No stop conditions triggered.

## Backend (ofijan-backend)

| Area | Evidence |
|---|---|
| Payment | `app/Services/Payment/PaymentService.php`, `app/Services/SubscriptionPaymentService.php` (race-safe initiate: row lock + partial unique index on open requests; snapshot `plan_name`/`plan_price`), `routes/api/v1/payment.php` |
| Payment approval → subscription | `SubscriptionPaymentService::approvePayment()` — creates `Subscription` (`source='payment'`), status active, end = now + `plan.duration_days` |
| Subscription | `app/Models/Subscription.php` (user_id, plan_id, start_date, end_date, status, source), `routes/api/v1/subscription.php` |
| Plans | `plans` table (name, price decimal, duration_days, is_active, feature_limits JSON, soft deletes) — **can represent Tutorial Package with zero schema changes**; existing plans: Free (0), Premium (500) |
| Student | `users.phone_number`, `users.department_id`, `users.university_id` — profile requirements already representable |
| Department | `Department::exams()` hasMany + `Exam.department_id` FK — direct exam↔department relationship |
| Authorization | `app/Services/EntitlementService.php` — audience model: `public`/`premium`/`tutorial`/`specific`; **tutorial inherits all premium entitlements**; `applyAudienceFilter()` used by exam/quiz/short-note/material listings |
| Tutorial status | `User::isTutorial()` = active subscription whose plan name contains "tutorial"; `UserResource` exposes `is_tutorial` + `plan_label` |
| Existing Tutorial UI | CMS `PremiumStatusCard` renders a purple "Tutorial Status" variant from `is_tutorial` |

## CMS (ofijan-cms)

| Area | Evidence |
|---|---|
| Students mgmt | `/admin/users` (browse users), `/admin/students/[id]` (detail), backend-driven via `studyAdminApi` |
| Subscriptions | `adminApi.getAllSubscriptions()` → `GET /admin/subscriptions` (paginated, eager user+plan) |
| Payments | `/admin/payments` + detail; `payment-api.ts` `getAdminPayments` |
| Plans mgmt | `/admin/settings` (features page) — Tutorial Package managed here once seeded |
| Analytics | `/admin/revenue`, `use-admin-data.ts` hooks |
| Navigation | `src/components/layout/sidebar-config.ts` (grouped config, e.g. "Payments & Revenue") |

## Frontend (ofijan-new-front)

| Area | Evidence |
|---|---|
| Registration/Profile | `src/app/student/profile` → `StudentProfile.tsx` (saves phone + departmentId via `PUT /profile`) |
| Pricing/Plans | `src/shared/pages/PricingPage.tsx` (loads `GET /plans`, filters paid) |
| Payment flow | `src/shared/components/payment/SubscriptionPage.tsx` at `/student/premium` — initiate → proof upload → pending banner; duplicate-pending guarded |
| Subscription state | `PremiumStatusCard.tsx` (already handles `is_tutorial`) |
| Dashboard | `/` = `HomePage` (server aggregate) + client sections (`HomeDepartmentsGrid`) |
| API client | `apiClient.payment.initiate/submitProof/getMyPendingPayment/getMySubscription/getPlans` |

## Database map (actual)

```
users.department_id → departments.id        (student scope)
users.phone_number                   (profile requirement)
exams.department_id → departments.id        (exam scope)
subscriptions.plan_id → plans.id            (subscription state)
subscription_payments.plan_id → plans.id    (payment state, idempotent open-request)
audience column on exams/quizzes/short notes/study materials → EntitlementService
```

## Reuse map

```
REUSE WITHOUT MODIFICATION
  Payment core + verification + approval + idempotency
  Subscription activation / expiry logic
  EntitlementService audience model (tutorial included)
  Registration, profile save, pricing page, subscription page

EXTEND
  Backend: seed Tutorial Package plan; add eligibility-gated purchase +
  department-scoped exam endpoints; admin tutorial-students/analytics endpoints
  CMS: Tutorial Students view + sidebar entry
  Frontend: Tutorial Package page + department section on home dashboard

NEW CODE REQUIRED
  PlanTutorialPackageSeeder, TutorialPackageController (+routes),
  CMS tutorial-students page, frontend tutorial-package page,
  student department section on home

DO NOT TOUCH
  Payment core, payment verification, subscription activation,
  EntitlementService canAccess/applyAudienceFilter semantics, registration
```

## API map (new)

```
GET  /api/v1/tutorial-package              auth  → plan info + eligibility checklist + package state
POST /api/v1/tutorial-package/purchase     auth  → eligibility gate → initiatePayment (idempotent) 
GET  /api/v1/tutorial-package/department-exams  auth → department-scoped exams (server-side dept)
GET  /api/v1/admin/tutorial-students       admin → filtered/paginated tutorial subscribers
GET  /api/v1/admin/tutorial-students/analytics admin → totals + per-department aggregates
```

## Security

- Purchase eligibility and department resolution happen **server-side from the
  authenticated user**; no endpoint accepts a client department id for scoping.
- Price always resolved from the `plans` row; client sends only `plan_id`.
- Idempotency inherited from `initiatePayment` (open-request unique index).
- Exam access remains governed by `EntitlementService::applyAudienceFilter`
  (tutorial audience protected; other students unaffected).
