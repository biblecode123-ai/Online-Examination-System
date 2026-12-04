# Comprehensive Platform Database Design

This document outlines the expanded database schema, heavily detailing the **Exams** and **Questions** architecture, alongside the **Study Plans** and **Core User** systems. It explicitly excludes tables related to Blogs, Scholarships, Milestones, and Ads as requested.

## Entity Relationship Diagram

```mermaid
erDiagram
    %% ==========================================
    %% USERS & SYSTEM CORE
    %% ==========================================
    users ||--o| user_profiles : "has"
    users ||--o{ user_activity_logs : "logs"
    users ||--o{ user_daily_analytics : "has"
    users ||--o{ student_exam_preferences : "sets"
    users ||--o{ leaderboards : "ranks_in"

    %% ==========================================
    %% CURRICULUM HIERARCHY
    %% ==========================================
    curricula ||--o{ courses : "contains"
    courses ||--o{ chapters : "contains"
    chapters ||--o{ topics : "contains"
    courses ||--o{ blueprints : "has"
    blueprints ||--o{ blueprint_areas : "has"
    blueprint_areas ||--o{ blueprint_competencies : "has"

    %% ==========================================
    %% QUESTION BANK SYSTEM
    %% ==========================================
    courses ||--o{ questions : "categorizes"
    chapters ||--o{ questions : "categorizes"
    topics ||--o{ questions : "categorizes"
    
    question_groups ||--o{ questions : "groups"
    passages ||--o{ questions : "context_for"
    instructions ||--o{ questions : "instructs"
    
    questions ||--o{ question_options : "has_multiple_choice"
    questions ||--o{ blank_answers : "has_fill_in_blanks"
    questions ||--o{ essay_answers : "has_essays"
    questions ||--o{ matching_pairs : "has_matching"
    questions ||--o{ question_images : "has_media"
    
    questions ||--o| ai_question_explanations : "has_ai_help"
    questions ||--o| question_stats : "tracks_metrics"
    question_options ||--o| option_statistics : "tracks_metrics"
    questions ||--o{ question_feedback : "receives_user_reports"
    question_shuffle_rules ||--o{ questions : "controls_randomization"

    %% ==========================================
    %% EXAM ENGINE
    %% ==========================================
    categories ||--o{ exam_categories : "structures"
    exam_categories ||--o{ exams : "categorizes"
    
    exams ||--o{ exam_modes : "supports (timed, practice, etc)"
    exams ||--o| exam_shuffle_settings : "uses_rules"
    exams ||--o{ exam_questions : "contains_bridge"
    questions ||--o{ exam_questions : "used_in_bridge"
    
    users ||--o{ exam_attempts : "takes"
    exams ||--o{ exam_attempts : "has"
    exam_attempts ||--o{ student_answers : "records"
    questions ||--o{ student_answers : "answered_in"

    %% ==========================================
    %% DAILY QUIZZES & LEADERBOARDS
    %% ==========================================
    daily_quizzes ||--o{ daily_quiz_questions : "contains_bridge"
    questions ||--o{ daily_quiz_questions : "used_in_bridge"
    users ||--o{ daily_quiz_answers : "answers"
    daily_quiz_questions ||--o{ daily_quiz_answers : "receives"
    users ||--o{ quiz_leaderboards : "ranks_in"

    %% ==========================================
    %% STUDY PLANS & DIAGNOSTICS
    %% ==========================================
    users ||--o{ study_plans : "creates"
    study_plans ||--o{ study_plan_targets : "targets"
    study_plans ||--o{ study_plan_availabilities : "schedules_time"
    study_plans ||--o{ study_plan_tasks : "contains_tasks"
    study_plans ||--o{ study_plan_notifications : "triggers"
    
    study_plan_tasks ||--o| study_sessions : "fulfilled_by"
    study_sessions ||--o{ study_quizzes : "generates"
    study_quizzes ||--o{ study_quiz_answers : "has"
    questions ||--o{ study_quiz_answers : "asked_in"

    topics ||--o{ study_materials : "provides_notes"
    users ||--o{ student_topic_performances : "tracks_mastery"
    users ||--o{ student_weakness_snapshots : "snapshots_weaknesses"
    users ||--o{ study_prescriptions : "gets_ai_prescriptions"
```

## Detailed System Breakdown

### 1. Question Bank System (Core)
The question bank is highly complex to support multiple types of questions and analytics:
*   **`questions`**: The central entity linking to `courses`, `chapters`, and `topics`.
*   **Question Types / Formats**: Handled by related tables like `question_options` (Multiple Choice), `blank_answers` (Fill in the blanks), `essay_answers` (Free text), and `matching_pairs` (Match columns).
*   **Context**: `passages` (Reading comprehension texts), `instructions` (Shared instructions for a block of questions), and `question_groups` (Grouping sub-questions together).
*   **Analytics**: `question_stats` and `option_statistics` track difficulty, times answered, and which options students fall for. `ai_question_explanations` provide AI-generated hints.

### 2. Exam Engine
*   **`exams`**: The overarching assessment container, structured via `exam_categories`.
*   **`exam_questions`**: Pivot table mapping specific questions into an exam.
*   **`exam_modes` & `exam_shuffle_settings`**: Determine if the exam is timed, practice, strict, and how questions/options are randomized.
*   **`exam_attempts` & `student_answers`**: The tracking of a user's specific run through an exam and the precise answers they submitted for each question.

### 3. Daily Quizzes & Leaderboards
*   **`daily_quizzes`**: Short, daily generated assessments.
*   **`daily_quiz_questions` & `daily_quiz_answers`**: Mapping questions to the daily quiz and tracking student responses.
*   **`leaderboards` & `quiz_leaderboards`**: Gamification tables tracking top scores across the platform.

### 4. Curriculum & Study Plans
*   **Curriculum hierarchy**: `curricula` -> `courses` -> `chapters` -> `topics`. Includes `blueprints` for structuring exam weights.
*   **Study Execution**: `study_plans` break down into `study_plan_tasks`, which are fulfilled in tracked `study_sessions`. Short `study_quizzes` pull from the `questions` table to verify knowledge mid-session.
*   **Diagnostics**: `student_topic_performances`, `student_weakness_snapshots`, and `study_prescriptions` analyze `student_answers` and `study_quiz_answers` to find weaknesses and recommend `study_materials`.
