# Ofijan Database Schema Documentation

This document provides a comprehensive map of the Ofijan database schema. The database has been cleaned to remove all tables, columns, and foreign keys related to **Blogs (Posts, Comments, Likes, Media, Categories, Tags)** and **Scholarships**.

---

## 1. Authentication, Authorization & User Profiles

### `users`
Core user accounts and login credentials.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string) - Full name
  - `email` (string, Unique)
  - `password` (string) - Hashed password
  - `role` (enum: `'admin'`, `'encoder'`, `'student'`, `'teacher'`) - Defaults to `'student'`
  - `phone_number` (string, Nullable)
  - `telegram_username` (string, Nullable)
  - `telegram_chat_id` (string, Nullable)
  - `telegram_user_id` (string, Nullable, Unique)
  - `telegram_link_code` (string, Nullable)
  - `telegram_link_expires_at` (timestamp, Nullable)
  - `must_change_password` (boolean) - Defaults to `false`
  - `avatar` (string, Nullable)
  - `email_verified` (boolean) - Defaults to `false`
  - `is_active` (boolean) - Defaults to `true`
  - `is_premium` (boolean) - Defaults to `false`
  - `premium_expires_at` (timestamp, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable) - Soft deletes

---

### `user_profiles`
Detailed profile data for students, including CV metadata and preferences.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, Unique, FK to `users.id` ON DELETE CASCADE)
  - `cv_data` (text, Nullable) - CV text/JSON content
  - `job_preferences` (json, Nullable) - Job matching preferences
  - `phone_number` (string, 20, Nullable)
  - `telegram_link_code` (string, 255, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `roles`
System-defined roles for Access Control.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string, Unique) - Human-readable name
  - `slug` (string, Unique) - Machine name
  - `description` (text, Nullable)
  - `created_by` (bigint, Nullable, FK to `users.id` ON DELETE SET NULL)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `permissions`
Granular authorization capabilities.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string, Unique)
  - `slug` (string, Unique)
  - `description` (text, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `permission_role`
Pivot table linking permissions to roles.
- **Columns**:
  - `permission_id` (bigint, FK to `permissions.id` ON DELETE CASCADE)
  - `role_id` (bigint, FK to `roles.id` ON DELETE CASCADE)
- **Indexes**:
  - Primary Key: `(permission_id, role_id)`

---

### `role_user`
Pivot table linking roles to users.
- **Columns**:
  - `role_id` (bigint, FK to `roles.id` ON DELETE CASCADE)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
- **Indexes**:
  - Primary Key: `(role_id, user_id)`

---

## 2. Academics & Course Structures

### `colleges`
Higher education institutions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string)
  - `abbreviation` (string, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable) - Soft deletes

---

### `departments`
Academic fields within colleges.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string)
  - `college_id` (bigint, FK to `colleges.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable) - Soft deletes

---

### `curricula`
Academic course programs per department.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string)
  - `version` (string, Nullable)
  - `academic_year` (string, 20, Nullable)
  - `description` (text, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `department_id` (bigint, FK to `departments.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `courses`
Core university courses.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `curriculum_id` (bigint, FK to `curricula.id` ON DELETE CASCADE)
  - `department_id` (bigint, Nullable, FK to `departments.id` ON DELETE SET NULL)
  - `code` (string, 20, Nullable)
  - `name` (string)
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Note:** Fields `credit_hours`, `year_level`, `semester`, `description`, and `learning_objectives` are defined in the `Course` model but are **not present in the base migration** for the `courses` table.

---

### `chapters`
Chapters grouping topics inside a course.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `course_id` (bigint, FK to `courses.id` ON DELETE CASCADE)
  - `name` (string)
  - `order_index` (integer) - Defaults to `0`
  - `description` (text, Nullable)
  - `learning_objectives` (json, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `topics`
Core learning subjects mapped inside chapters.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `topic_name` (string)
  - `category_id` (bigint, Nullable, FK to `exam_categories.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `sub_topics`
Refined subdivisions of topics.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `topic_id` (bigint, FK to `topics.id` ON DELETE CASCADE)
  - `name` (string)
  - `description` (text, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `study_materials`
Revision resources, notes, and textbook attachments.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `title` (string)
  - `description` (text, Nullable)
  - `type` (enum: `'blueprint'`, `'short_note'`, `'book'`, `'other'`) - Defaults to `'other'`
  - `file_path` (string) - Storage path
  - `original_filename` (string, Nullable)
  - `file_extension` (string, Nullable)
  - `file_size` (bigint, Nullable) - Size in bytes
  - `department_id` (bigint, Nullable, FK to `departments.id` ON DELETE SET NULL)
  - `created_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `is_active` (boolean) - Defaults to `true`
  - `download_count` (integer) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

## 3. Exams, Quizzes & Questions

### `exam_categories`
Categories defining exam topics (e.g. Exit Exams, Certification Exams).
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string)
  - `slug` (string, Unique)
  - `description` (text, Nullable)
  - `status` (enum: `'active'`, `'inactive'`, `'draft'`) - Defaults to `'active'`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `exams`
Exam sheets consisting of clustered questions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `category_id` (bigint, FK to `exam_categories.id` ON DELETE CASCADE)
  - `exam_title` (string)
  - `description` (text, Nullable)
  - `exam_type` (enum: `'normal'`, `'gaming'`, `'daily_quiz'`) - Defaults to `'normal'`
  - `total_time` (integer) - Duration in minutes
  - `created_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `is_active` (boolean) - Defaults to `true`
  - `is_public` (boolean) - Defaults to `true`
  - `is_featured` (boolean) - Defaults to `false`
  - `show_in_public_list` (boolean) - Defaults to `true`
  - `allow_student_access_without_login` (boolean) - Defaults to `false`
  - `require_admin_approval_for_public` (boolean) - Defaults to `false`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `exam_modes`
System settings for different exam modes.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string, Unique) - E.g. `'study'`, `'test'`, `'gaming'`, `'real_state'`
  - `description` (string, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `exam_questions`
Many-to-many link table mapping questions to exams.
- **Columns**:
  - `exam_id` (bigint, FK to `exams.id` ON DELETE CASCADE)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
- **Indexes**:
  - Primary Key: `(exam_id, question_id)`

---

### `questions`
System questions for tests and quizzes.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `exam_id` (bigint, FK to `exams.id`)
  - `sub_topic_id` (bigint, Nullable, FK to `sub_topics.id`) - **Primary curriculum anchor**
  - `course_id` (bigint, Nullable, FK to `courses.id`) - **Legacy** (kept for backward compatibility)
  - `chapter_id` (bigint, Nullable, FK to `chapters.id`) - **Legacy** (kept for backward compatibility)
  - `question_text` (text)
  - `question_type` (enum: `'mcq'`, `'true_false'`, `'short_answer'`, `'essay'`)
  - `domain` (enum: `'cognitive'`, `'affective'`, `'psychomotor'`, Nullable)
  - `difficulty` (enum: `'easy'`, `'medium'`, `'hard'`, Nullable) - **Admin-controlled**
  - `difficulty_level` (enum: `'easy'`, `'medium'`, `'hard'`, `'very_hard'`, Nullable) - **Legacy**
  - `year_relevance` (string, 20, Nullable)
  - `points` (integer, Nullable) - Defaults to `1`
  - `explanation` (text, Nullable)
  - `approved` (boolean) - Defaults to `false`
  - `created_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `order_number` (integer) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable) - Soft deletes

---

### `question_options`
Multiple-choice answers corresponding to MCQ questions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `option_text` (text)
  - `is_correct` (boolean) - Defaults to `false`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable) - Soft deletes

---

### `question_images`
Illustrations and graphics tied to questions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `image_url` (string, 255)
  - `created_at` (timestamp) - Defaults to current timestamp

---

### `passages`
Passage attachments for reading comprehension questions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `title` (string, Nullable)
  - `content` (longText)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `instructions`
System instructions for exams, passages, or questions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `content` (longText)
  - `type` (enum: `'global'`, `'exam'`, `'passage'`, `'group'`, `'question'`)
  - `context_type` (string, Nullable) - Polymorphic reference (e.g., `'Exam'`)
  - `context_id` (bigint, Nullable) - Polymorphic ID
  - `order_index` (integer) - Defaults to `0`
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Composite Index: `(context_type, context_id)`

---

### `question_groups`
Clusters of questions structured together (e.g. sections).
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `exam_id` (bigint, FK to `exams.id` ON DELETE CASCADE)
  - `title` (string)
  - `description` (text, Nullable)
  - `order_index` (integer) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `question_settings`
Global thresholds for difficulty classifications.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `easy_threshold_percentage` (integer) - Defaults to `70`
  - `medium_threshold_percentage` (integer) - Defaults to `40`
  - `auto_suggest_difficulty` (boolean) - Defaults to `false`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `question_shuffle_rules`
Fine-grained rules controlling how options and question sequences shuffle.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `exam_id` (bigint, FK to `exams.id` ON DELETE CASCADE)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `shuffle_options` (boolean) - Defaults to `true`
  - `option_groups` (json, Nullable) - Related options grouped together
  - `keep_correct_position` (boolean) - Defaults to `false`
  - `shuffle_notes` (text, Nullable)
  - `choice_positions` (json, Nullable)
  - `position_constraints` (json, Nullable)
  - `shuffle_strategy` (enum: `'random'`, `'weighted'`, `'pattern'`, `'fixed'`) - Defaults to `'random'`
  - `shuffle_weights` (json, Nullable)
  - `position_patterns` (json, Nullable)
  - `preserve_relative_order` (boolean) - Defaults to `false`
  - `fixed_positions` (json, Nullable)
  - `enable_adaptive_shuffling` (boolean) - Defaults to `false`
  - `adaptive_rules` (json, Nullable)
  - `created_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)
- **Indexes**:
  - Unique composite index: `(exam_id, question_id)`

---

### `ai_question_explanations`
AI-generated explanation cache matching a student's answer.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `student_answer` (text)
  - `ai_explanation` (text)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `question_feedback`
User feedback reports on errors, clarity, or typos.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `exam_attempt_id` (bigint, Nullable, FK to `exam_attempts.id` ON DELETE SET NULL)
  - `feedback_type` (string) - E.g. `'wrong_answer'`, `'typo'`
  - `comment` (text, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Composite Index: `(user_id, question_id)`

---

### Specialized Question Types
These tables hold additional attributes mapping 1-to-1 or 1-to-many to `questions`:
- **`essay_answers`**: Holds the `reference_answer` (text) for essay questions.
- **`blank_answers`**: Holds the `correct_answer` (string, 255) for fill-in-the-blank questions.
- **`matching_pairs`**: Holds `left_item` (text) and `right_item` (text) for matchmaking questions.

---

## 4. Student Attempts & Activity Logs

### `exam_attempts`
Saves student metadata per exam run.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `exam_id` (bigint, FK to `exams.id` ON DELETE CASCADE)
  - `score` (decimal, 8, 2, Nullable)
  - `points` (integer) - Defaults to `0`
  - `current_question_index` (integer) - Defaults to `0`
  - `attempt_status` (enum: `'active'`, `'completed'`) - Defaults to `'active'`
  - `mode` (enum: `'study'`, `'test'`, `'gaming'`, `'real_exam'`) - Defaults to `'test'`
  - `source` (string, Nullable)
  - `start_time` (timestamp, Nullable)
  - `end_time` (timestamp, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `student_answers`
Individual question responses made during an attempt.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `exam_attempt_id` (bigint, FK to `exam_attempt.id` ON DELETE CASCADE)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `selected_option_id` (bigint, Nullable, FK to `question_options.id` ON DELETE SET NULL)
  - `is_correct` (boolean) - Defaults to `false`
  - `time_taken` (integer, Nullable) - Duration in seconds
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `student_testimonials`
System feedback testimonies approved for main pages.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `testimonial` (text)
  - `rating` (integer) - Defaults to `5` (1 to 5)
  - `is_approved` (boolean) - Defaults to `false`
  - `is_featured` (boolean) - Defaults to `false`
  - `student_name` (string, Nullable)
  - `student_avatar` (string, Nullable)
  - `course_or_exam` (string, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `student_activity_logs`
Logs of user interactions for analytics and fraud detection.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `activity_type` (string) - E.g. `'start_exam'`, `'view_material'`
  - `reference_id` (bigint, Nullable)
  - `description` (text, Nullable)
  - `user_agent` (string, 500, Nullable)
  - `ip_address` (string, 45, Nullable)
  - `session_id` (string, 100, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `teacher_students`
Pivot association between teachers and their respective students.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `teacher_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Unique composite index: `(teacher_id, student_id)`

---

### `exam_students`
Assigned exam sheets assigned by teachers to students.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `exam_id` (bigint, FK to `exams.id` ON DELETE CASCADE)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `assigned_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Unique composite index: `(exam_id, student_id)`

---

## 5. Gamification, Points & Leaderboards

### `points_settings`
Configurable parameters determining point amounts for accomplishments.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `key` (string, 100, Unique) - E.g. `'referral_points'`
  - `value` (text)
  - `group` (enum: `'referral'`, `'learning'`, `'social'`, `'session'`, `'limits'`, `'premium'`) - Defaults to `'learning'`
  - `description` (string, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `updated_by` (bigint, Nullable, FK to `users.id` ON DELETE SET NULL)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `points_ledger`
Detailed transactional log documenting point acquisitions or reductions.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `points` (integer) - Defaults to `0`
  - `source_type` (string, Nullable) - E.g. `'DailyQuizAttempt'`
  - `source_id` (bigint, Nullable)
  - `meta` (json, Nullable) - Contextual JSON parameters
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `user_activity_sessions`
Keeps track of student study sessions for screen time rewards.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `start_time` (timestamp)
  - `end_time` (timestamp, Nullable)
  - `duration_minutes` (integer) - Defaults to `0`
  - `device_info` (json, Nullable)
  - `ip_address` (string, 45, Nullable)
  - `user_agent` (string, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `fraud_logs`
Logs of flagged anomalies (e.g. speed solving, double tabs) representing cheating.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `fraud_type` (string)
  - `severity` (enum: `'low'`, `'medium'`, `'high'`, `'critical'`) - Defaults to `'medium'`
  - `details` (json, Nullable)
  - `points_deducted` (integer) - Defaults to `0`
  - `is_resolved` (boolean) - Defaults to `false`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `user_rewards`
Prizes or items unlocked by students redeeming points.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `reward_type` (string)
  - `status` (enum: `'pending'`, `'active'`, `'expired'`, `'revoked'`) - Defaults to `'pending'`
  - `start_date` (timestamp, Nullable)
  - `end_date` (timestamp, Nullable)
  - `source` (string) - Defaults to `'points_redemption'`
  - `meta` (json, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `leaderboards`
Real-time high score rankings for standard examinations.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `exam_id` (bigint, Nullable, FK to `exams.id` ON DELETE CASCADE)
  - `score` (decimal, 8, 2)
  - `rank` (integer)
  - `time_taken` (integer) - Duration in seconds
  - `leaderboard_type` (string, Nullable)
  - `accuracy_rate` (decimal, 5, 2, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `leaderboard_snapshots`
Cached historic leaderboards (Daily, Weekly, Monthly) for point analytics.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `period` (enum: `'daily'`, `'weekly'`, `'monthly'`, `'all_time'`) - Defaults to `'all_time'`
  - `points` (integer) - Defaults to `0`
  - `rank` (integer) - Defaults to `0`
  - `referral_count` (integer) - Defaults to `0`
  - `activity_score` (integer) - Defaults to `0`
  - `period_start` (timestamp)
  - `period_end` (timestamp)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Unique composite index: `(period, user_id, period_start)`

---

### `quiz_leaderboards`
Leaderboards specifically tracking point progress from Daily Quizzes.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `total_points` (integer) - Defaults to `0`
  - `correct_answers` (integer) - Defaults to `0`
  - `incorrect_answers` (integer) - Defaults to `0`
  - `quizzes_attempted` (integer) - Defaults to `0`
  - `accuracy_rate` (decimal, 5, 2) - Defaults to `0`
  - `period_start` (date)
  - `period_end` (date)
  - `period_type` (enum: `'daily'`, `'weekly'`, `'monthly'`)
  - `rank` (integer, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Unique composite index: `(user_id, period_type, period_start)`

---

## 6. Study Plans & Adaptive Learning

### `study_plans`
Revision study plan guides chosen by students to prepare for targets.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `department_id` (bigint, FK to `departments.id` ON DELETE CASCADE)
  - `purpose` (string) - E.g. `'exit_exam'`, `'entrance_exam'`
  - `stream` (string, Nullable)
  - `exam_date` (date, Nullable)
  - `status` (string) - Defaults to `'active'` (e.g. `'active'`, `'completed'`)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_plan_targets`
Target courses or chapters tracked within a student's study plan.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_plan_id` (bigint, FK to `study_plans.id` ON DELETE CASCADE)
  - `target_type` (string) - E.g. `'course'`, `'chapter'`, `'topic'`
  - `course_id` (bigint, Nullable, FK to `courses.id` ON DELETE CASCADE)
  - `chapter_id` (bigint, Nullable, FK to `chapters.id` ON DELETE CASCADE)
  - `topic_id` (bigint, Nullable, FK to `topics.id` ON DELETE CASCADE)
  - `sub_topic_id` (bigint, Nullable) - Mapped subtopic
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_plan_availabilities`
Configured day-of-week hour windows when a student is free to study.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_plan_id` (bigint, FK to `study_plans.id` ON DELETE CASCADE)
  - `day_of_week` (integer) - 0 (Sunday) to 6 (Saturday)
  - `start_time` (time)
  - `end_time` (time)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_plan_tasks`
Tasks generated within time slots to achieve targets.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_plan_id` (bigint, FK to `study_plans.id` ON DELETE CASCADE)
  - `study_plan_target_id` (bigint, FK to `study_plan_targets.id` ON DELETE CASCADE)
  - `title` (string)
  - `description` (text, Nullable)
  - `scheduled_date` (date)
  - `start_time` (time)
  - `end_time` (time)
  - `status` (string) - Defaults to `'pending'` (e.g. `'pending'`, `'completed'`, `'skipped'`)
  - `order` (integer) - Defaults to `1`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_sessions`
Actual duration entries confirming a student revised a task.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_plan_task_id` (bigint, FK to `study_plan_tasks.id` ON DELETE CASCADE)
  - `started_at` (timestamp)
  - `ended_at` (timestamp, Nullable)
  - `actual_minutes` (integer, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_quizzes`
Short quizzes generated to test the student at the end of a task.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_plan_task_id` (bigint, FK to `study_plan_tasks.id` ON DELETE CASCADE)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `size` (integer) - Defaults to `5` (number of questions)
  - `score` (integer, Nullable)
  - `status` (string) - Defaults to `'pending'` (e.g., `'completed'`)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_quiz_answers`
Answers logged during study quizzes.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `study_quiz_id` (bigint, FK to `study_quizzes.id` ON DELETE CASCADE)
  - `question_id` (bigint, FK to `questions.id` ON DELETE CASCADE)
  - `selected_option_id` (bigint, Nullable, FK to `question_options.id` ON DELETE SET NULL)
  - `is_correct` (boolean) - Defaults to `false`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `student_weakness_snapshots`
Strength/Weakness snapshots analyzed by course/chapter/topic.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `analyzed_type` (string) - E.g. `'topic'`, `'chapter'`, `'course'`
  - `reference_id` (bigint) - Reference ID of the course/chapter/topic
  - `reference_name` (string, Nullable)
  - `score` (decimal, 5, 2) - Percentage score (0 - 100)
  - `classification` (string) - E.g., `'strong'`, `'average'`, `'weak'`
  - `total_questions_attempted` (integer) - Defaults to `0`
  - `correct_answers` (integer) - Defaults to `0`
  - `calculated_at` (timestamp)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `study_prescriptions`
Adaptive learning prescription lists generated to target weaknesses.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `title` (string)
  - `overall_score` (decimal, 5, 2, Nullable)
  - `weak_areas` (json) - List of weak course sections
  - `strong_areas` (json) - List of strong course sections
  - `recommended_notes` (json) - Recommended short notes links
  - `recommended_questions` (json) - Questions suggested for review
  - `recommended_topics` (json) - Topics prioritized for revision
  - `estimated_study_minutes` (integer) - Defaults to `0`
  - `status` (string) - Defaults to `'active'`
  - `generated_at` (timestamp)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `student_topic_performance`
Long-term mastery indicators compiled per topic.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `student_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `topic_id` (bigint, FK to `topics.id` ON DELETE CASCADE)
  - `total_questions` (integer) - Defaults to `0`
  - `correct_answers` (integer) - Defaults to `0`
  - `wrong_answers` (integer) - Defaults to `0`
  - `mastery_score` (decimal, 5, 2) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
- **Indexes**:
  - Unique composite index: `(student_id, topic_id)`

---

## 7. Payments, Subscriptions & Monetization

### `plans`
Membership billing tiers (pricing, duration).
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string)
  - `price` (decimal, 10, 2) - Subscription price
  - `duration_days` (integer) - E.g. `30` days
  - `description` (text, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `subscriptions`
Active premium subscriptions bought by students.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `plan_id` (bigint, Nullable, FK to `plans.id` ON DELETE SET NULL)
  - `start_date` (timestamp)
  - `end_date` (timestamp)
  - `status` (enum: `'active'`, `'expired'`, `'cancelled'`) - Defaults to `'active'`
  - `source` (enum: `'payment'`, `'admin'`, `'giveaway'`)
  - `created_by` (bigint, Nullable, FK to `users.id` ON DELETE SET NULL)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `subscription_payments`
Manual/bank payments awaiting admin validation.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `plan_id` (bigint, FK to `plans.id` ON DELETE CASCADE)
  - `amount` (decimal, 10, 2)
  - `screenshot` (string, Nullable) - Storage URL of bank receipt
  - `status` (enum: `'pending'`, `'approved'`, `'rejected'`) - Defaults to `'pending'`
  - `transaction_id` (string, Nullable, Unique)
  - `payment_method` (string, Nullable)
  - `notes` (text, Nullable)
  - `admin_id` (bigint, Nullable, FK to `users.id` ON DELETE SET NULL)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `payment_accounts`
Bank account templates visible to users for manual transfers.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `name` (string) - E.g. Commercial Bank of Ethiopia
  - `account_number` (string)
  - `account_holder_name` (string, Nullable)
  - `bank_name` (string)
  - `account_type` (string) - E.g. `'bank'`, `'telebirr'`
  - `qr_code` (string, Nullable)
  - `instructions` (text, Nullable)
  - `is_active` (boolean) - Defaults to `true`
  - `sort_order` (integer) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)
  - `deleted_at` (timestamp, Nullable)

---

### `payments`
Automated Chapa API payment logs.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `user_id` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `service_name` (string)
  - `amount` (decimal, 10, 2)
  - `currency` (string, 3) - Defaults to `'ETB'`
  - `transaction_reference` (string, Unique)
  - `chapa_tx_id` (string, Nullable)
  - `payment_status` (enum: `'pending'`, `'completed'`, `'failed'`, `'cancelled'`) - Defaults to `'pending'`
  - `paid_at` (timestamp, Nullable)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

## 8. Advertisement System & Offline Delta Sync

### `ads`
Banner advertisements running in the mobile/web UI.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `title` (string)
  - `description` (text)
  - `ad_type` (enum: `'image'`, `'video'`, `'text'`)
  - `media_url` (string, Nullable)
  - `placement` (string) - Placement location code
  - `start_date` (date)
  - `expiration_date` (date)
  - `is_active` (boolean) - Defaults to `true`
  - `created_by` (bigint, FK to `users.id` ON DELETE CASCADE)
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `ad_media`
Carousel images mapping to a slideshow advertisement banner.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `ad_id` (bigint, FK to `ads.id` ON DELETE CASCADE)
  - `url` (string)
  - `media_type` (enum: `'image'`, `'video'`)
  - `caption` (string, Nullable)
  - `sort_order` (integer) - Defaults to `0`
  - `created_at` (timestamp)
  - `updated_at` (timestamp)

---

### `delta_sync_tracking`
Logs deleted primary IDs of models to sync mobile clients offline.
- **Columns**:
  - `id` (bigint, PK, Auto-increment)
  - `model_type` (string, 255) - E.g. `'App\\Models\\Exam'`
  - `model_id` (bigint)
  - `deleted_at` (timestamp)
  - `created_at` (timestamp) - Defaults to current timestamp
- **Indexes**:
  - Composite Index: `(model_type, deleted_at)`
