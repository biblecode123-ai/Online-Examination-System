<?php

/**
 * Seeds the E2E fixtures into the configured database:
 *   - a Real Exam category
 *   - a college + the "Computer Science" department of that category
 *   - a teacher account
 *   - two students of that department and one student of another department
 *
 * Usage: php database/e2e-seed.php
 */

use App\Models\College;
use App\Models\Department;
use App\Models\ExamCategory;
use App\Models\Role;
use App\Models\TeacherStudent;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$category = ExamCategory::updateOrCreate(
    ['slug' => 'real-exam'],
    ['name' => 'Real Exam', 'is_real_exam' => true, 'is_active' => 1]
);

$college = College::firstOrCreate(['name' => 'E2E College']);

$department = Department::updateOrCreate(
    ['name' => 'Computer Science'],
    ['abbreviation' => 'CS', 'college_id' => $college->id, 'exam_category_id' => $category->id]
);

$otherDepartment = Department::updateOrCreate(
    ['name' => 'Mechanical Engineering'],
    ['abbreviation' => 'ME', 'college_id' => $college->id, 'exam_category_id' => $category->id]
);

$teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher', 'description' => 'Teacher']);
$studentRole = Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student', 'description' => 'Student']);

$teacher = User::updateOrCreate(
    ['email' => 'e2e.teacher@ofijan.test'],
    [
        'name' => 'E2E Teacher',
        'password' => Hash::make('teacher-secret'),
        'role_id' => $teacherRole->id,
        'is_active' => 1,
        'email_verified' => 1,
        'must_change_password' => 0,
    ]
);

$makeStudent = function (string $email, string $name, Department $department) use ($studentRole) {
    $student = User::updateOrCreate(
        ['email' => $email],
        [
            'name' => $name,
            'password' => Hash::make('student-secret'),
            'role_id' => $studentRole->id,
            'department_id' => $department->id,
            'is_active' => 1,
            'email_verified' => 1,
            'must_change_password' => 0,
        ]
    );

    return $student;
};

$student = $makeStudent('e2e.student@ofijan.test', 'E2E Student', $department);
$secondStudent = $makeStudent('e2e.student2@ofijan.test', 'E2E Student Two', $department);
$otherStudent = $makeStudent('e2e.other@ofijan.test', 'E2E Other Student', $otherDepartment);

foreach ([$student, $secondStudent, $otherStudent] as $one) {
    TeacherStudent::firstOrCreate(['teacher_id' => $teacher->id, 'student_id' => $one->id]);
}

echo json_encode([
    'category_id' => $category->id,
    'department_id' => $department->id,
    'other_department_id' => $otherDepartment->id,
    'teacher_id' => $teacher->id,
    'student_id' => $student->id,
    'second_student_id' => $secondStudent->id,
    'other_student_id' => $otherStudent->id,
], JSON_PRETTY_PRINT) . PHP_EOL;
