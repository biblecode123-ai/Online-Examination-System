<?php

/**
 * End-to-end verification of the teacher Real Exam workflow against a running
 * backend (php artisan serve).
 *
 * Steps:
 *   1. log in as the teacher
 *   2. create a Real Exam with a department, a duration and a password
 *   3. add questions to the exam
 *   4. save the exam structure (general instructions, one part with a shared
 *      passage, one section, one independent question)
 *   5. assign the students of the department
 *   6. log in as an assigned student and read the exam + the questions
 *   7. log in as an unassigned student and prove the exam is not reachable
 *
 * Usage: php database/e2e-teacher-exam.php [baseUrl]
 */

$baseUrl = rtrim($argv[1] ?? 'http://127.0.0.1:8001', '/');
$api = $baseUrl . '/api';

$results = [];
$failures = 0;

function request(string $method, string $url, ?array $body = null, ?string $token = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: application/json', 'Content-Type: application/json'];

    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 60,
    ]);

    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $response = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['status' => 0, 'body' => $error, 'json' => null];
    }

    return [
        'status' => $status,
        'body' => $response,
        'json' => json_decode($response, true),
    ];
}

function check(string $label, bool $ok, string $detail = ''): void
{
    global $results, $failures;

    $results[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];

    if (!$ok) {
        $failures++;
    }

    echo ($ok ? "  PASS  " : "  FAIL  ") . $label . ($detail !== '' ? " — {$detail}" : '') . PHP_EOL;
}

echo "E2E teacher Real Exam workflow against {$baseUrl}\n\n";

// ── 1. Teacher login ────────────────────────────────────────────────────────
echo "1. Teacher login\n";
$login = request('POST', $api . '/login', [
    'email' => 'e2e.teacher@ofijan.test',
    'password' => 'teacher-secret',
]);
$teacherToken = $login['json']['token'] ?? $login['json']['data']['token'] ?? null;
check('teacher receives an access token', (bool) $teacherToken, 'status ' . $login['status']);

if (!$teacherToken) {
    echo "\nCannot continue without a token. Response: " . substr((string) $login['body'], 0, 500) . "\n";
    exit(1);
}

// ── 2. The teacher catalogue exposes the Real Exam category ────────────────
echo "\n2. Teacher category catalogue\n";
$categories = request('GET', $api . '/teacher/categories', null, $teacherToken);
$categoryList = $categories['json']['categories'] ?? $categories['json'] ?? [];
$realExam = null;
foreach ((array) $categoryList as $category) {
    if (($category['slug'] ?? '') === 'real-exam' || ($category['is_real_exam'] ?? false)) {
        $realExam = $category;
        break;
    }
}
check('the Real Exam category is offered', (bool) $realExam, 'status ' . $categories['status']);

// ── 3. The departments of the category ─────────────────────────────────────
$departments = request('GET', $api . '/exam-categories/' . ($realExam['id'] ?? 0) . '/departments', null, $teacherToken);
$departmentList = $departments['json']['departments'] ?? $departments['json']['data'] ?? $departments['json'] ?? [];
$department = null;
foreach ((array) $departmentList as $candidate) {
    if (($candidate['name'] ?? '') === 'Computer Science') {
        $department = $candidate;
        break;
    }
}
check('the Computer Science department is offered', (bool) $department, 'status ' . $departments['status']);

if (!$realExam || !$department) {
    echo "\nCannot continue without the category and the department.\n";
    exit(1);
}

// ── 4. Create the exam ─────────────────────────────────────────────────────
echo "\n3. Create the Real Exam\n";
$create = request('POST', $api . '/teacher/exams', [
    'exam_title' => 'E2E Real Exam',
    'description' => 'Created by the E2E run',
    'category_id' => $realExam['id'],
    'department_id' => $department['id'],
    'password' => 'e2e-secret',
    'total_time' => 45,
    'passing_percentage' => 50,
], $teacherToken);
$exam = $create['json']['exam'] ?? null;
check('the exam is created', $create['status'] === 201 && !empty($exam['id']), 'status ' . $create['status'] . ' ' . substr((string) $create['body'], 0, 200));
check('the exam keeps the department', (int) ($exam['department_id'] ?? 0) === (int) $department['id']);
check('the exam is not premium', empty($exam['is_premium']));

if (!$exam) {
    exit(1);
}
$examId = (int) $exam['id'];

// ── 5. A non Real Exam category is refused ─────────────────────────────────
echo "\n4. Category and department guards\n";
$refused = request('POST', $api . '/teacher/exams', [
    'exam_title' => 'E2E Wrong Category',
    'category_id' => 999999,
    'department_id' => $department['id'],
    'password' => 'e2e-secret',
    'total_time' => 45,
], $teacherToken);
check('an unknown category is refused', in_array($refused['status'], [404, 422], true), 'status ' . $refused['status']);

$noDepartment = request('POST', $api . '/teacher/exams', [
    'exam_title' => 'E2E No Department',
    'category_id' => $realExam['id'],
    'password' => 'e2e-secret',
    'total_time' => 45,
], $teacherToken);
check('a missing department is refused', $noDepartment['status'] === 422, 'status ' . $noDepartment['status']);

// ── 6. Add questions ───────────────────────────────────────────────────────
echo "\n5. Questions\n";
$questions = request('POST', $api . '/teacher/exams/' . $examId . '/questions', [
    'questions' => [
        [
            'question_text' => 'Which part belongs to the shared passage?',
            'question_type' => 'multiple_choice',
            'points' => 2,
            'options' => [
                ['option_text' => 'Part I', 'is_correct' => true],
                ['option_text' => 'Part II', 'is_correct' => false],
            ],
        ],
        [
            'question_text' => 'Which section holds the algebra questions?',
            'question_type' => 'multiple_choice',
            'points' => 2,
            'options' => [
                ['option_text' => 'Section 2', 'is_correct' => true],
                ['option_text' => 'Section 1', 'is_correct' => false],
            ],
        ],
        [
            'question_text' => 'This question belongs to no part at all.',
            'question_type' => 'true_false',
            'points' => 1,
            'options' => [
                ['option_text' => 'True', 'is_correct' => true],
                ['option_text' => 'False', 'is_correct' => false],
            ],
        ],
    ],
], $teacherToken);
$created = $questions['json']['questions'] ?? [];
check('the three questions are created', $questions['status'] === 201 && count($created) === 3, 'status ' . $questions['status']);
$questionIds = array_map(fn ($q) => (int) $q['id'], $created);

// ── 7. Save the structure ──────────────────────────────────────────────────
echo "\n6. Exam structure\n";
$structure = request('PUT', $api . '/teacher/exams/' . $examId . '/structure', [
    'instructions' => '<p>Answer every question. The clock starts when you begin.</p>',
    'sections' => [
        [
            'heading_style' => 'part',
            'numbering_style' => 'roman',
            'title' => 'Reading Comprehension',
            'instructions' => '<p>Read the passage and answer the question.</p>',
            'shared_material_type' => 'passage',
            'shared_material_content' => '<p>The quick brown fox jumps over the lazy dog.</p>',
            'media_references' => [],
            'question_ids' => [$questionIds[0] ?? 0]],
            'order' => 0,
        ],
        [
            'heading_style' => 'section',
            'numbering_style' => 'arabic',
            'title' => 'Algebra',
            'instructions' => '<p>Show your working.</p>',
            'shared_material_type' => 'none',
            'shared_material_content' => '',
            'media_references' => [],
            'question_ids' => [$questionIds[1] ?? 0]],
            'order' => 1,
        ],
    ],
    'independent_question_ids' => [$questionIds[2] ?? 0],
], $teacherToken);
check('the structure is saved', in_array($structure['status'], [200, 201], true), 'status ' . $structure['status'] . ' ' . substr((string) $structure['body'], 0, 200));

$readStructure = request('GET', $api . '/teacher/exams/' . $examId . '/structure', null, $teacherToken);
$readSections = $readStructure['json']['sections'] ?? [];
check('the structure is read back', $readStructure['status'] === 200 && count($readSections) === 2, 'status ' . $readStructure['status']);
check('the general instructions are persisted', str_contains((string) ($readStructure['json']['instructions'] ?? ''), 'Answer every question'));
check('the shared passage is persisted', str_contains((string) ($readSections[0]['shared_material_content'] ?? ''), 'quick brown fox'));
check('the headings never say "group"', ! preg_match('/group/i', json_encode($readSections)));

// ── 8. Assign the students ─────────────────────────────────────────────────
echo "\n7. Student assignment\n";
$studentList = request('GET', $api . '/teacher/students?per_page=50', null, $teacherToken);
$rows = $studentList['json']['data'] ?? $studentList['json'] ?? [];
$inDepartment = [];
$otherDepartmentStudents = [];
foreach ((array) $rows as $row) {
    $student = $row['student'] ?? $row;
    $name = $student['department']['name'] ?? ($student['department_name'] ?? '');
    if (($student['email'] ?? '') === 'e2e.other@ofijan.test') {
        $otherDepartmentStudents[] = (int) $student['id'];
        continue;
    }
    if ($name === 'Computer Science' || $student['department_id'] === $department['id']) {
        $inDepartment[] = (int) $student['id'];
    }
}
check('the teacher sees the students of the department', count($inDepartment) >= 2, 'found ' . count($inDepartment));
check('the student list carries the department', count($otherDepartmentStudents) === 1);

$assign = request('POST', $api . '/teacher/exams/' . $examId . '/assign-students', [
    'student_ids' => array_merge($inDepartment, $otherDepartmentStudents),
], $teacherToken);
check('the assignment succeeds', $assign['status'] === 200, 'status ' . $assign['status'] . ' ' . substr((string) $assign['body'], 0, 200));
check('only the students of the department are assigned', (int) ($assign['json']['assigned_count'] ?? 0) === count($inDepartment), 'assigned ' . ($assign['json']['assigned_count'] ?? '?') . ' of ' . count($inDepartment));
check('the other department is skipped', (int) ($assign['json']['skipped_count'] ?? 0) === count($otherDepartmentStudents));

$assignAgain = request('POST', $api . '/teacher/exams/' . $examId . '/assign-students', [
    'student_ids' => $inDepartment,
], $teacherToken);
check('a duplicate assignment is refused', (int) ($assignAgain['json']['assigned_count'] ?? 0) === 0, 'assigned ' . ($assignAgain['json']['assigned_count'] ?? '?'));

// ── 9. Student view ─────────────────────────────────────────────────────────
echo "\n8. Student view\n";
$studentLogin = request('POST', $api . '/login', [
    'email' => 'e2e.student@ofijan.test',
    'password' => 'student-secret',
]);
$studentToken = $studentLogin['json']['token'] ?? $studentLogin['json']['data']['token'] ?? null;
check('the student can log in', (bool) $studentToken, 'status ' . $studentLogin['status']);

$otherLogin = request('POST', $api . '/login', [
    'email' => 'e2e.other@ofijan.test',
    'password' => 'student-secret',
]);
$otherToken = $otherLogin['json']['token'] ?? $otherLogin['json']['data']['token'] ?? null;
check('the second student can log in', (bool) $otherToken, 'status ' . $otherLogin['status']);

if ($studentToken) {
    $catalogue = request('GET', $api . '/v1/exams/public', null, $studentToken);
    $catalogueBody = (string) $catalogue['body'];
    check('the exam is listed in the catalogue', str_contains($catalogueBody, 'E2E Real Exam'), 'status ' . $catalogue['status']);

    $questionsForStudent = request('GET', $api . '/v1/exams/public/' . $examId . '/questions', null, $studentToken);
    $payload = $questionsForStudent['json'] ?? [];
    $sections = $payload['sections'] ?? [];
    check('the student receives the questions', $questionsForStudent['status'] === 200 && count($payload['questions'] ?? []) === 3, 'status ' . $questionsForStudent['status'] . ' ' . substr((string) $questionsForStudent['body'], 0, 200));
    check('the student receives the sections', count($sections) === 2, 'sections: ' . count($sections));
    check('the exam instructions reach the student', str_contains((string) ($payload['general_instructions'] ?? ''), 'Answer every question'));
    check('the part carries its shared passage', str_contains((string) ($sections[0]['shared_material_content'] ?? ''), 'quick brown fox'));
    check('the part heading is "Part I"', str_contains((string) ($sections[0]['formatted_heading'] ?? ''), 'Part I'), (string) ($sections[0]['formatted_heading'] ?? ''));
    check('the section heading is "Section 2"', str_contains((string) ($sections[1]['formatted_heading'] ?? ''), 'Section 2'), (string) ($sections[1]['formatted_heading'] ?? ''));
    check('no answer key is exposed', ! str_contains((string) $questionsForStudent['body'], 'is_correct'));
}

if ($otherToken) {
    $denied = request('GET', $api . '/v1/exams/public/' . $examId . '/questions', null, $otherToken);
    check('a student of another department cannot read the questions', in_array($denied['status'], [403, 404], true), 'status ' . $denied['status']);
}

echo "\n";
echo $failures === 0
    ? "E2E: all checks passed\n"
    : "E2E: {$failures} check(s) failed\n";

exit($failures === 0 ? 0 : 1);
