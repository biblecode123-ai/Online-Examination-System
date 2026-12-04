# Curriculum API Documentation

This document provides a comprehensive guide for developers integrating with the Curriculum subsystem of the **Ofijan Backend**. The curriculum system is structured hierarchically to organize academic content and manage assessment generation.

> **Note:** This documentation reflects the actual table schemas defined in the latest migrations. Fields not present in the migration files (e.g., `credit_hours`, `year_level`, `semester` on `courses`) are omitted from schemas below, even if referenced in older model definitions.

---

## 1. System Hierarchy Overview

The curriculum system follows a strict one-to-many cascading hierarchy:

```mermaid
graph TD
    College["1. College (e.g., Engineering)"]
    --> Department["2. Department (e.g., Computer Science)"]
    --> Curriculum["3. Curriculum (e.g., CS Curriculum 2026)"]
    --> Course["4. Course (e.g., Database Systems)"]
    --> Chapter["5. Chapter (e.g., Chapter 3: Relational Algebra)"]
    --> Topic["6. Topic (e.g., Join Operations)"]
    --> SubTopic["7. SubTopic (e.g., Natural Join, Left Outer Join)"]
```

- **Colleges & Departments:** Global academic containers.
- **Curricula:** Versions of curriculum frameworks scoped to a department and academic year.
- **Courses:** Individual course modules within a curriculum.
- **Chapters:** Modular segments within a course.
- **Topics & SubTopics:** Fine-grained concept nodes. Questions are anchored primarily to `SubTopic` (via `sub_topic_id`), with legacy fallback support for `course_id`, `chapter_id`, and `topic_id`.

---

## 2. Authentication & Authorization

Endpoints are organized into two access tiers:
1. **Public/Read Access:** Available to authenticated users (Bearer Tokens via Laravel Sanctum) with roles `admin`, `student`, or `teacher`. Some basic directory routes (e.g. listing all departments or colleges) are completely public.
2. **Admin/Write Access:** Requires the `admin` role (enforced via `auth:sanctum` and `role:admin` middleware).

Include the authorization header in all requests requiring authentication:
```http
Authorization: Bearer {your_access_token}
Accept: application/json
```

---

## 3. Curriculum API Endpoints Summary

### Public / Read Endpoints (Admin, Student, Teacher)
| Method | Endpoint | Description | Auth Required |
|:---|:---|:---|:---|
| **GET** | `/api/colleges` | List colleges (paginated) | No |
| **GET** | `/api/colleges/list-all` | List all colleges for dropdowns | No |
| **GET** | `/api/colleges/{id}` | Get college details with its departments | No |
| **GET** | `/api/colleges/{id}/departments` | Get departments by college | No |
| **GET** | `/api/departments` | List departments (paginated) | No |
| **GET** | `/api/departments/list-all` | List all departments for dropdowns | No |
| **GET** | `/api/departments/{id}` | Get department details | No |
| **GET** | `/api/curriculum/tree/{departmentId}` | Get the complete curriculum tree structure | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/curricula/{departmentId}` | List all curricula under a department | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/curricula/{id}` | Get details of a curriculum (with courses) | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/courses/{id}` | Get details of a course (with chapters) | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/courses/curriculum/{curriculumId}`| List all courses under a curriculum | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/chapters/{id}` | Get details of a chapter (with topics) | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/chapters/course/{courseId}` | List all chapters under a course | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/topics/chapter/{chapterId}` | List all topics under a chapter | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/department/{departmentId}/courses` | List all courses under a department | Yes (`admin,student,teacher`) |
| **GET** | `/api/curriculum/course/{courseId}/analytics` | Get analytics overview of a course | Yes (`admin,student,teacher`) |
| **GET** | `/api/topics` | List topics with question count (paginated) | No |
| **GET** | `/api/topics/{id}` | Get topic details with approved questions | No |
| **GET** | `/api/topics/grouped` | Get topics grouped by difficulty | No |

> **Note on `question_type`:** As of migration `2026_06_14_000001`, the `question_type` enum values are `mcq`, `true_false`, `short_answer`, and `essay`. Legacy values (`multiple_choice`, `matching`, `blank`) have been migrated.

### Admin Write Endpoints (Admin CRUD)
| Method | Endpoint | Description | Auth Required |
|:---|:---|:---|:---|
| **POST** | `/api/colleges` | Create a new college | Yes (`admin`) |
| **PUT** | `/api/colleges/{id}` | Update an existing college | Yes (`admin`) |
| **DELETE** | `/api/colleges/{id}` | Delete a college | Yes (`admin`) |
| **POST** | `/api/departments` | Create a new department | Yes (`admin`) |
| **PUT** | `/api/departments/{id}` | Update an existing department | Yes (`admin`) |
| **DELETE** | `/api/departments/{id}` | Delete a department | Yes (`admin`) |
| **POST** | `/api/curriculum/curricula` | Create a new curriculum | Yes (`admin`) |
| **PUT** | `/api/curriculum/curricula/{id}` | Update an existing curriculum | Yes (`admin`) |
| **DELETE** | `/api/curriculum/curricula/{id}` | Delete a curriculum | Yes (`admin`) |
| **POST** | `/api/curriculum/courses` | Create a new course | Yes (`admin`) |
| **PUT** | `/api/curriculum/courses/{id}` | Update an existing course | Yes (`admin`) |
| **DELETE** | `/api/curriculum/courses/{id}` | Delete a course | Yes (`admin`) |
| **POST** | `/api/curriculum/chapters` | Create a new chapter | Yes (`admin`) |
| **PUT** | `/api/curriculum/chapters/{id}` | Update an existing chapter | Yes (`admin`) |
| **DELETE** | `/api/curriculum/chapters/{id}` | Delete a chapter | Yes (`admin`) |
| **POST** | `/api/topics` | Create a new topic | Yes (`admin`) |
| **PUT** | `/api/admin/topics/{id}` | Update an existing topic | Yes (`admin`) |
| **DELETE** | `/api/admin/topics/{id}` | Delete a topic | Yes (`admin`) |

---

## 4. Endpoint Specifications

### 4.1 Colleges & Departments APIs

#### List All Colleges
- **Route:** `GET /api/colleges/list-all`
- **Auth:** Public
- **Response (200 OK):**
```json
[
  {
    "id": 1,
    "name": "College of Engineering and Technology",
    "abbreviation": "COET",
    "created_at": "2026-06-19T06:00:00.000000Z",
    "updated_at": "2026-06-19T06:00:00.000000Z",
    "deleted_at": null
  }
]
```

#### List All Departments
- **Route:** `GET /api/departments/list-all`
- **Auth:** Public
- **Response (200 OK):**
```json
{
  "success": true,
  "data": [
    {
      "id": 1,
      "name": "Computer Science & Engineering",
      "college_id": 1,
      "created_at": "2026-06-19T06:00:00.000000Z",
      "updated_at": "2026-06-19T06:00:00.000000Z",
      "deleted_at": null
    }
  ]
}
```

#### Store Department
- **Route:** `POST /api/departments`
- **Auth:** Required (`admin` role)
- **Request Body:**
```json
{
  "college_id": 1,
  "name": "Electrical & Computer Engineering"
}
```
- **Response (201 Created):**
```json
{
  "success": true,
  "message": "Department created successfully",
  "data": {
    "id": 2,
    "college_id": 1,
    "name": "Electrical & Computer Engineering",
    "updated_at": "2026-06-19T07:12:00.000000Z",
    "created_at": "2026-06-19T07:12:00.000000Z"
  }
}
```

---

### 4.2 Curriculum APIs

#### Get Curriculum Tree
Retrieves a complete nested tree structure of all curricula, courses, chapters, and topics under a specific department. Excellent for frontend tree view navigation.
- **Route:** `GET /api/curriculum/tree/{departmentId}`
- **Auth:** Required (`admin`, `student`, or `teacher` role)
- **Response (200 OK):**
```json
{
  "data": [
    {
      "id": 1,
      "department_id": 1,
      "name": "Computer Science Curriculum",
      "version": "v1.2",
      "academic_year": "2025/2026",
      "description": "Standard four-year computer science track.",
      "is_active": true,
      "courses": [
        {
          "id": 5,
          "curriculum_id": 1,
          "department_id": 1,
          "code": "CS-311",
          "name": "Database Systems",
          "is_active": true,
          "chapters": [
            {
              "id": 10,
              "course_id": 5,
              "name": "Relational Model & Relational Algebra",
              "order_index": 1,
              "description": "Fundamental mathematics of databases.",
              "learning_objectives": ["Apply selection and projection operators", "Calculate cartesian products"],
              "is_active": true,
              "topics": [
                {
                  "id": 45,
                  "chapter_id": 10,
                  "course_id": 5,
                  "topic_name": "Join Operations",
                  "description": "Combining tables using inner, outer, and cross joins.",
                  "learning_objectives": ["Identify natural joins", "Write outer join syntax"],
                  "is_active": true,
                  "questions_count": 14
                }
              ]
            }
          ]
        }
      ]
    }
  ]
}
```

#### Store Curriculum
- **Route:** `POST /api/curriculum/curricula`
- **Auth:** Required (`admin` role)
- **Request Body:**
```json
{
  "department_id": 1,
  "name": "Computer Science Curriculum",
  "version": "v1.3",
  "academic_year": "2026/2027",
  "description": "Updated CS curriculum containing AI coursework.",
  "is_active": true
}
```
- **Response (201 Created):**
```json
{
  "data": {
    "id": 2,
    "department_id": 1,
    "name": "Computer Science Curriculum",
    "version": "v1.3",
    "academic_year": "2026/2027",
    "description": "Updated CS curriculum containing AI coursework.",
    "is_active": true,
    "updated_at": "2026-06-19T07:15:30.000000Z",
    "created_at": "2026-06-19T07:15:30.000000Z"
  }
}
```

---

### 4.3 Course APIs

#### Get Course Details
- **Route:** `GET /api/curriculum/courses/{id}`
- **Auth:** Required (`admin`, `student`, or `teacher` role)
- **Response (200 OK):**
```json
{
  "data": {
    "id": 5,
    "curriculum_id": 1,
    "department_id": 1,
    "code": "CS-311",
    "name": "Database Systems",
    "is_active": true,
    "created_at": "2026-06-03T00:00:00.000000Z",
    "updated_at": "2026-06-03T00:00:00.000000Z",
    "chapters": [
      {
        "id": 10,
        "course_id": 5,
        "name": "Relational Model & Relational Algebra",
        "order_index": 1,
        "description": "Fundamental mathematics of databases.",
        "is_active": true,
        "topics_count": 4,
        "questions_count": 28
      }
    ],
    "curriculum": {
      "id": 1,
      "name": "Computer Science Curriculum",
      "version": "v1.2"
    }
  }
}
```

#### Store Course
- **Route:** `POST /api/curriculum/courses`
- **Auth:** Required (`admin` role)
- **Request Body:**
```json
{
  "curriculum_id": 1,
  "department_id": 1,
  "code": "CS-312",
  "name": "Software Engineering",
  "is_active": true
}
```
- **Response (201 Created):**
```json
{
  "data": {
    "id": 6,
    "curriculum_id": 1,
    "department_id": 1,
    "code": "CS-312",
    "name": "Software Engineering",
    "is_active": true,
    "updated_at": "2026-06-19T07:22:15.000000Z",
    "created_at": "2026-06-19T07:22:15.000000Z"
  }
}
```

#### Get Course Analytics
- **Route:** `GET /api/curriculum/course/{courseId}/analytics`
- **Auth:** Required (`admin`, `student`, or `teacher` role)
- **Response (200 OK):**
```json
{
  "data": {
    "course": {
      "id": 5,
      "name": "Database Systems",
      "code": "CS-311",
      "chapters_count": 8,
      "topics_count": 32,
      "questions_count": 142
    },
    "chapter_count": 8,
    "topic_count": 32,
    "question_count": 142,
    "study_material_count": 15
  }
}
```

---

### 4.4 Chapter APIs

#### Get Chapter Details
- **Route:** `GET /api/curriculum/chapters/{id}`
- **Auth:** Required (`admin`, `student`, or `teacher` role)
- **Response (200 OK):**
```json
{
  "data": {
    "id": 10,
    "course_id": 5,
    "name": "Relational Model & Relational Algebra",
    "order_index": 1,
    "description": "Fundamental mathematics of databases.",
    "learning_objectives": ["Apply selection and projection operators", "Calculate cartesian products"],
    "is_active": true,
    "created_at": "2026-06-03T00:00:00.000000Z",
    "updated_at": "2026-06-03T00:00:00.000000Z",
    "topics": [
      {
        "id": 45,
        "chapter_id": 10,
        "course_id": 5,
        "topic_name": "Join Operations",
        "description": "Combining tables using inner, outer, and cross joins.",
        "learning_objectives": ["Identify natural joins", "Write outer join syntax"],
        "is_active": true,
        "questions_count": 14
      }
    ],
    "course": {
      "id": 5,
      "name": "Database Systems",
      "code": "CS-311"
    }
  }
}
```

#### Store Chapter
- **Route:** `POST /api/curriculum/chapters`
- **Auth:** Required (`admin` role)
- **Request Body:**
```json
{
  "course_id": 5,
  "name": "SQL Query Language",
  "order_index": 2,
  "description": "DDL, DML, DCL commands, and subqueries.",
  "learning_objectives": ["Write nested subqueries", "Use aggregate functions"],
  "is_active": true
}
```
- **Response (201 Created):**
```json
{
  "data": {
    "id": 11,
    "course_id": 5,
    "name": "SQL Query Language",
    "order_index": 2,
    "description": "DDL, DML, DCL commands, and subqueries.",
    "learning_objectives": [
      "Write nested subqueries",
      "Use aggregate functions"
    ],
    "is_active": true,
    "updated_at": "2026-06-19T07:28:40.000000Z",
    "created_at": "2026-06-19T07:28:40.000000Z"
  }
}
```

---

### 4.5 Topic APIs

#### Get Topics List (Paginated)
- **Route:** `GET /api/topics`
- **Auth:** Public
- **Query Parameters:**
  - `search` / `query` (string, optional) - Filters by name or description.
  - `has_questions` (boolean, optional) - If `true`, only returns topics with questions.
  - `per_page` (integer, optional) - Items per page (default: 15).
  - `include` (string, optional) - Set to `questions` to load all associated questions (use with caution due to payload size).
- **Response (200 OK):**
```json
{
  "data": [
    {
      "id": 45,
      "topic_name": "Join Operations",
      "chapter_id": 10,
      "course_id": 5,
      "description": "Combining tables using inner, outer, and cross joins.",
      "difficulty_level": "intermediate",
      "estimated_hours": 3,
      "prerequisites": ["Basic relational algebra projection and selection"],
      "learning_objectives": ["Identify natural joins", "Write outer join syntax"],
      "tags": ["SQL", "Databases", "Relational Algebra"],
      "is_active": true,
      "questions_count": 14,
      "created_at": "2026-06-03T00:00:00.000000Z",
      "updated_at": "2026-06-03T00:00:00.000000Z"
    }
  ],
  "links": {
    "first": "http://localhost/api/topics?page=1",
    "last": "http://localhost/api/topics?page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "per_page": 15,
    "to": 1,
    "total": 1
  }
}
```

#### Store Topic
- **Route:** `POST /api/topics`
- **Auth:** Required (`admin` role)
- **Request Body:**
```json
{
  "topic_name": "Normalization",
  "chapter_id": 12,
  "course_id": 5,
  "description": "Database design normalization forms: 1NF, 2NF, 3NF, and BCNF.",
  "difficulty_level": "advanced",
  "estimated_hours": 5,
  "prerequisites": ["Functional Dependencies"],
  "learning_objectives": ["Identify partial dependencies", "Decompose to 3NF/BCNF"],
  "tags": ["Database Design", "Normalization"],
  "is_active": true
}
```
- **Response (201 Created):**
```json
{
  "data": {
    "id": 46,
    "topic_name": "Normalization",
    "chapter_id": 12,
    "course_id": 5,
    "description": "Database design normalization forms: 1NF, 2NF, 3NF, and BCNF.",
    "difficulty_level": "advanced",
    "estimated_hours": 5,
    "prerequisites": [
      "Functional Dependencies"
    ],
    "learning_objectives": [
      "Identify partial dependencies",
      "Decompose to 3NF/BCNF"
    ],
    "tags": [
      "Database Design",
      "Normalization"
    ],
    "is_active": true,
    "updated_at": "2026-06-19T07:35:10.000000Z",
    "created_at": "2026-06-19T07:35:10.000000Z"
  }
}
```

#### Update Topic
- **Route:** `PUT /api/admin/topics/{id}`
- **Auth:** Required (`admin` role)
- **Request Body:** Similar to store, but fields are `sometimes` validated (you can pass only what needs to be changed).
- **Response (200 OK):** Returns the updated Topic Resource JSON.

#### Delete Topic
- **Route:** `DELETE /api/admin/topics/{id}`
- **Auth:** Required (`admin` role)
- **Response (200 OK):**
```json
{
  "message": "Topic deleted successfully"
}
```

---

## 5. SubTopics Integration & Scaffolded Components

### 5.1 Questions Table Schema (per Migrations)

The `questions` table has been updated by two curriculum migrations. The relevant columns are:

| Column | Type | Notes |
|:---|:---|:---|
| `id` | bigint (PK) | |
| `exam_id` | bigint (FK) | `constrained('exams')` |
| `sub_topic_id` | bigint (FK) | **Primary curriculum anchor**. FK to `sub_topics`, nullable, `nullOnDelete`. |
| `course_id` | bigint (FK) | **Legacy.** FK to `courses`, nullable, `nullOnDelete`. |
| `chapter_id` | bigint (FK) | **Legacy.** FK to `chapters`, nullable, `nullOnDelete`. |
| `question_text` | text | |
| `question_type` | enum | Values: `'mcq'`, `'true_false'`, `'short_answer'`, `'essay'` |
| `domain` | enum | Learning domain: `'cognitive'`, `'affective'`, `'psychomotor'` (nullable) |
| `difficulty` | enum | **Admin-controlled.** Values: `'easy'`, `'medium'`, `'hard'` (nullable) |
| `difficulty_level` | enum | **Legacy.** Values: `'easy'`, `'medium'`, `'hard'`, `'very_hard'` (nullable) |
| `year_relevance` | string(20) | Nullable |
| `created_by` | bigint (FK) | |
| `approved` | boolean | |
| `points` | integer | |
| `order_number` | integer | |

**Key distinction:** `difficulty` is the **admin-controlled** field (simple 3-tier). `difficulty_level` is a **legacy** field kept for backward compatibility and analytics rollups.

### 5.2 Question Type Transition

The `question_type` enum was updated from legacy values to modern equivalents:

| Legacy Value | New Value |
|:---|:---|
| `multiple_choice` | `mcq` |
| `true_false` | `true_false` |
| `matching` | *(removed)* |
| `essay` | `essay` |
| `blank` | *(removed, replaced by `short_answer`)* |
| *(new)* | `short_answer` |

### 5.3 Status of SubTopics
While `SubTopic` is defined at the database layer and has fully configured Eloquent model relationships, **there is currently no direct CRUD API routing for SubTopics registered inside `routes/api.php`**.

Instead, `SubTopic` is integrated as follows:
1. **Curriculum Anchors on Questions:** Questions are anchored primarily to `sub_topic_id`. Legacy `course_id` and `chapter_id` foreign keys remain for backward compatibility.
2. **Study Plans:** Study plans target specific courses, chapters, topics, and subtopics via `targets.subTopic:id,name` relationships.
3. **Scaffolded Code Ready for Use:** The requests `StoreSubTopicRequest`, `UpdateSubTopicRequest`, and `SubTopicResource` are fully written and located in `app/Http/`.

### 5.4 Enabling Direct SubTopic CRUD Endpoints
To add direct CRUD endpoints for SubTopics, developers can bind the scaffolded components by taking the following steps:

#### Step 1: Create the SubTopicController
Create `app/Http/Controllers/Api/Curriculum/SubTopicController.php` using the existing request and resource classes:

```php
<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\SubTopic;
use App\Http\Requests\StoreSubTopicRequest;
use App\Http\Requests\UpdateSubTopicRequest;
use App\Http\Resources\SubTopicResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubTopicController extends Controller
{
    public function index(Request $request)
    {
        $query = SubTopic::query();
        if ($request->has('topic_id')) {
            $query->where('topic_id', $request->topic_id);
        }
        $perPage = $request->get('per_page', 15);
        return SubTopicResource::collection($query->paginate($perPage));
    }

    public function store(StoreSubTopicRequest $request): SubTopicResource
    {
        $subTopic = SubTopic::create($request->validated());
        return new SubTopicResource($subTopic);
    }

    public function show($id): SubTopicResource
    {
        $subTopic = SubTopic::findOrFail($id);
        return new SubTopicResource($subTopic);
    }

    public function update(UpdateSubTopicRequest $request, $id): SubTopicResource
    {
        $subTopic = SubTopic::findOrFail($id);
        $subTopic->update($request->validated());
        return new SubTopicResource($subTopic);
    }

    public function destroy($id): JsonResponse
    {
        $subTopic = SubTopic::findOrFail($id);
        $subTopic->delete();
        return response()->json(['message' => 'SubTopic deleted successfully']);
    }
}
```

#### Step 2: Register routes in `routes/api.php`
Register the routes inside the appropriate middleware groups:

```php
// Under the public/read endpoints group:
Route::get('/subtopics', [SubTopicController::class, 'index']);
Route::get('/subtopics/{id}', [SubTopicController::class, 'show']);

// Under the admin CRUD group:
Route::post('/subtopics', [SubTopicController::class, 'store']);
Route::put('/subtopics/{id}', [SubTopicController::class, 'update']);
Route::delete('/subtopics/{id}', [SubTopicController::class, 'destroy']);
```
