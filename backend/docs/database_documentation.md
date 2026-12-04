# Platform Database Documentation

This document serves as a data dictionary and architecture guide for the platform's core systems, detailing the purpose of every table related to Exams, Questions, Study Plans, and User Management. (Note: Tables relating to Blogs, Scholarships, Milestones, and Ads have been explicitly excluded).

---

## 1. Curriculum & Organization
These tables form the backbone of the educational content hierarchy.

| Table Name | Purpose |
| :--- | :--- |
| **`curricula`** | Represents a high-level educational standard (e.g., a specific country's syllabus or an international board). |
| **`courses`** | Represents individual subjects (e.g., Mathematics, Physics) that fall under a specific curriculum. |
| **`chapters`** | Major sections or units within a specific course. |
| **`topics`** | The granular, teachable items or sub-topics within a chapter. |
| **`study_materials`** | Educational notes, PDFs, or resources directly linked to specific topics to aid student learning. |
| **`categories` / `exam_categories`** | Organizational grouping for different types of exams and platform features. |
| **`departments` / `colleges`** | Administrative groupings used to categorize users or specific university-level exams. |

---

## 2. Question Bank System
The question bank supports multiple formats, shared contexts, and rich analytics.

| Table Name | Purpose |
| :--- | :--- |
| **`questions`** | The central repository for all questions. Anchored primarily to `sub_topic_id` (FK to `sub_topics`). Also has legacy links `course_id`, `chapter_id`, `topic_id`. Question types: `mcq`, `true_false`, `short_answer`, `essay`. Includes `difficulty` (admin-controlled), `domain` (cognitive/affective/psychomotor), `difficulty_level` (legacy), and `year_relevance`. |
| **`question_groups`** | Allows grouping multiple questions together under a single cohesive unit or theme. |
| **`passages`** | Stores long-form text (e.g., reading comprehension passages) that multiple questions can reference. |
| **`instructions`** | Reusable instructional text (e.g., "Choose the best answer from the options below") linked to questions. |
| **`question_options`** | Stores the multiple-choice options for a given question and marks which one is correct. |
| **`blank_answers`** | Stores the correct string answers for fill-in-the-blank style questions. |
| **`essay_answers`** | Stores rubric or keyword requirements for open-ended essay questions. |
| **`matching_pairs`** | Stores the key-value pairs for "match the following" question types. |
| **`question_images`** | Holds media and images associated with a specific question. |
| **`ai_question_explanations`** | AI-generated hints, explanations, and walkthroughs for understanding a question's solution. |
| **`question_stats`** | Tracks global metrics for a question (e.g., total attempts, success rate) to dynamically adjust difficulty. |
| **`option_statistics`** | Tracks how often specific wrong options (distractors) are chosen by students. |
| **`question_feedback`** | Stores reports from users when they flag a question as incorrect, ambiguous, or having a typo. |
| **`question_shuffle_rules`** | Rules engine determining how options and question parts should be randomized when presented to the student. |

---

## 3. Exam Engine
Handles formal assessments, mock tests, and student attempts.

| Table Name | Purpose |
| :--- | :--- |
| **`exams`** | The main entity representing a test. Configured with timers, passing marks, and access controls. |
| **`exam_questions`** | Pivot table mapping specific questions from the Question Bank into a specific exam. |
| **`exam_modes`** | Defines the conditions under which an exam is taken (e.g., Strict Timed, Practice Mode, Open Book). |
| **`exam_shuffle_settings`** | Defines the randomization logic for the exam (e.g., shuffling question order, option order). |
| **`blueprints` / `blueprint_areas`** | Defines the structural weighting of an exam (e.g., "Entrance Exam: 30% Math, 70% Science") down to specific competencies (`blueprint_competencies`). |
| **`exam_attempts`** | Records when a user starts an exam, tracking their start time, end time, and final calculated score. |
| **`student_answers`** | Extremely granular table tracking exactly what the student submitted for each specific question during an `exam_attempt`. |
| **`user_exams` / `user_exam_attempts`** | Tracks exams specifically assigned to or purchased by a user. |
| **`student_exam_preferences`** | Stores user settings regarding how they prefer to take their tests. |

---

## 4. Quizzes & Leaderboards
Gamification and daily engagement tables.

| Table Name | Purpose |
| :--- | :--- |
| **`daily_quizzes`** | Represents a short, auto-generated daily challenge for users. |
| **`daily_quiz_questions`** | Pivot linking specific questions to today's daily quiz. |
| **`daily_quiz_answers`** | Tracks student responses specifically for daily quizzes. |
| **`leaderboards`** | General ranking table for student performance across the platform. |
| **`quiz_leaderboards`** | Specific rankings based purely on daily/weekly quiz performance. |

---

## 5. Study Plans & Diagnostics
The AI-driven system for tracking mastery, finding weaknesses, and scheduling study time.

| Table Name | Purpose |
| :--- | :--- |
| **`study_plans`** | The overarching study schedule created by a student. |
| **`study_plan_targets`** | What the student is aiming for (e.g., a specific Exam or Course mastery). |
| **`study_plan_availabilities`** | The user's logged schedule indicating when they are free to study. |
| **`study_plan_tasks`** | Specific, timed blocks of study generated for the user (e.g., "Review topic X at 4 PM"). |
| **`study_plan_notifications`** | Reminders scheduled to alert the student before a task begins. |
| **`study_sessions`** | The actual execution log of a student sitting down to study a specific task. |
| **`study_quizzes`** | Short, dynamic assessments generated mid-study session to verify the student grasped the material. |
| **`study_quiz_answers`** | The student's responses during a study session quiz. |
| **`student_topic_performances`** | A continuously updated table tracking a student's mastery score (0-100) on every single topic. |
| **`student_weakness_snapshots`** | Periodic historical snapshots capturing what the student was weak at on a specific date. |
| **`study_prescriptions`** | AI-generated "prescriptions" recommending exactly what notes to read and questions to practice to fix identified weaknesses. |

---

## 6. Core System & Users

| Table Name | Purpose |
| :--- | :--- |
| **`users`** | Core authentication and user account table. |
| **`user_profiles`** | Extended demographic and academic information about the user. |
| **`roles` / `permissions`** | Role-Based Access Control (RBAC) determining if a user is a student, teacher, admin, etc. |
| **`user_activity_logs`** | Audit trail of actions taken by the user on the platform. |
| **`user_daily_analytics`** | Aggregated daily metrics (time spent on platform, questions answered) for the user dashboard. |
| **`system_settings` / `feature_settings`** | Global configuration flags for enabling/disabling platform features. |
| **`system_analytics`** | Global platform health and usage metrics for admins. |
