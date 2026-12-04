# Ofijan Exam Analytics Data Contract

*Authoritative Source: `ofijan-backend`*
*Document Version: 1.0*

This document defines the authoritative data contract and calculation formulas for all exam analytics across the Ofijan platform.

---

## 1. Core Metrics Definitions & Calculation Formulas

| Metric | Definition | Calculation / SQL Logic |
| :--- | :--- | :--- |
| **Unique Students** | Total distinct student users who have participated in at least one exam attempt. | `ExamAttempt::distinct('user_id')->count('user_id')` |
| **Total Attempts** | Total number of exam attempts recorded in the system across all statuses. | `ExamAttempt::count()` |
| **Completed Attempts** | Total exam attempts that have reached the completed / submitted status. | `ExamAttempt::where('status', 'completed')->count()` |
| **Active Attempts** | Total exam attempts currently in progress / incomplete status. | `ExamAttempt::where('status', 'in_progress')->count()` |
| **Passes** | Total completed attempts where the score meets or exceeds the passing threshold. | `ExamAttempt::where('status', 'completed')->where('passed', true)->count()` (or `score >= passing_score`) |
| **Fails** | Total completed attempts where the score falls below the passing threshold. | `ExamAttempt::where('status', 'completed')->where('passed', false)->count()` |
| **Pass Rate** | Percentage of completed attempts resulting in a pass. | `(Passes / Completed Attempts) * 100` (rounded to 2 decimal places) |
| **Average Score** | Mean score across all completed exam attempts. | `ExamAttempt::where('status', 'completed')->avg('score')` |
| **Retakes** | Attempts beyond the first attempt by the same user for the same exam. | Count of attempts per user per exam where attempt number > 1 (`attempt_number > 1` or ranked by timestamp). |
| **First-time Participants** | Students whose total completed attempts count equals 1. | Users with exactly 1 total attempt. |
| **Returning Participants** | Students who have completed 2 or more attempts across exams. | Users with >= 2 total attempts. |

---

## 2. Aggregation Levels

All metrics can be aggregated at the following authoritative levels via backend services (`AdminBiDashboardService`, `AnalyticsService`, `PerformanceAggregationService`):
1. **Category Level**: Aggregated across all exams belonging to an exam category.
2. **Department Level**: Aggregated across departments.
3. **Exam Level**: Aggregated per individual exam.
4. **Time Level**: Aggregated daily, monthly, or within custom date ranges (`created_at` / `approved_at`).
5. **Mode Level**: Aggregated by exam mode (Study, Test, etc.).

---

## 3. CMS & Frontend Integration Rules

- The CMS and frontend MUST NOT independently calculate counts, pass rates, or averages from raw attempt arrays.
- All metrics MUST be consumed directly from backend analytical endpoints (`/api/admin/bi/...` or equivalent).
