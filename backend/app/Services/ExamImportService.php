<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Department;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExamImportService
{
    /**
     * Extract questions list from various JSON shapes.
     */
    public function extractQuestions(array $data): array
    {
        if (isset($data['questions']) && is_array($data['questions'])) {
            return $data['questions'];
        }
        if (isset($data['exams']) && is_array($data['exams']) && isset($data['exams'][0]['questions'])) {
            return $data['exams'][0]['questions'];
        }
        if (isset($data['exam']['questions']) && is_array($data['exam']['questions'])) {
            return $data['exam']['questions'];
        }
        if (isset($data[0]['questions']) && is_array($data[0]['questions'])) {
            return $data[0]['questions'];
        }
        return [];
    }

    /**
     * Extract exam metadata detected from JSON.
     */
    public function extractExamMetadata(array $data): array
    {
        $rawExam = [];
        if (isset($data['exam']) && is_array($data['exam'])) {
            $rawExam = $data['exam'];
        } elseif (isset($data['exams']) && is_array($data['exams']) && isset($data['exams'][0])) {
            $rawExam = $data['exams'][0];
        } elseif (isset($data[0]) && is_array($data[0])) {
            $rawExam = $data[0];
        } else {
            $rawExam = $data;
        }

        $title = $rawExam['exam_title'] ?? $rawExam['title'] ?? $rawExam['name'] ?? null;
        $desc = $rawExam['description'] ?? null;
        $totalTime = $rawExam['total_time'] ?? $rawExam['duration_minutes'] ?? null;
        $categoryId = $rawExam['category_id'] ?? null;
        $departmentId = $rawExam['department_id'] ?? null;
        $passingPercentage = $rawExam['passing_percentage'] ?? null;
        $academicYear = $rawExam['academic_year'] ?? null;
        $isPremium = isset($rawExam['is_premium']) ? (bool)$rawExam['is_premium'] : (isset($rawExam['audience']) && $rawExam['audience'] === 'premium');

        return [
            'exam_title' => $title,
            'description' => $desc,
            'total_time' => $totalTime ? (int)$totalTime : null,
            'category_id' => $categoryId ? (int)$categoryId : null,
            'department_id' => $departmentId ? (int)$departmentId : null,
            'passing_percentage' => $passingPercentage !== null ? (int)$passingPercentage : 50,
            'academic_year' => $academicYear,
            'is_premium' => $isPremium,
            'database_id' => $rawExam['database_id'] ?? $rawExam['id'] ?? null,
            'external_id' => $rawExam['external_id'] ?? null,
        ];
    }

    /**
     * Validate payload, detect metadata, audit question completeness.
     */
    public function validatePayload(array $data): array
    {
        $report = [
            'valid' => true,
            'schema_version' => $data['schema_version'] ?? '1.0',
            'operation' => 'create_new',
            'errors' => [],
            'warnings' => [],
            'detected_metadata' => [],
            'question_audit' => [
                'total_questions' => 0,
                'total_marks' => 0,
                'missing_explanation_count' => 0,
                'missing_correct_answer_count' => 0,
                'empty_options_count' => 0,
                'issues' => [],
            ],
            'questions_preview' => [],
        ];

        // Check if data indicates an update operation
        $metadata = $this->extractExamMetadata($data);
        $report['detected_metadata'] = $metadata;

        $hasExistingId = !empty($metadata['database_id']);
        if (($data['operation'] ?? '') === 'update_existing' || $hasExistingId) {
            $report['operation'] = 'update_existing';
            if ($hasExistingId) {
                $report['warnings'][] = "File contains existing database_id ({$metadata['database_id']}). If imported as a new exam, new IDs will be generated.";
            }
        }

        $rawQuestions = $this->extractQuestions($data);
        if (empty($rawQuestions)) {
            $report['valid'] = false;
            $report['errors'][] = 'No questions found in uploaded JSON. Ensure questions are defined in a "questions" array.';
            return $report;
        }

        $report['question_audit']['total_questions'] = count($rawQuestions);
        $totalMarks = 0;
        $issues = [];
        $sanitizedQuestions = [];

        foreach ($rawQuestions as $index => $q) {
            $qNum = $index + 1;
            $text = $q['question_text'] ?? $q['text'] ?? $q['title'] ?? '';
            $points = isset($q['points']) ? (float)$q['points'] : (isset($q['marks']) ? (float)$q['marks'] : 1.0);
            if ($points <= 0) $points = 1.0;
            $totalMarks += $points;

            if (empty(trim((string)$text))) {
                $report['errors'][] = "Question #{$qNum}: Question text is missing or empty.";
            }

            // Options checking
            $rawOptions = $q['options'] ?? $q['questionOptions'] ?? $q['question_options'] ?? [];
            if (!is_array($rawOptions) || count($rawOptions) === 0) {
                $report['errors'][] = "Question #{$qNum}: No options provided.";
                $report['question_audit']['empty_options_count']++;
            } else {
                $correctCount = 0;
                $sanitizedOptions = [];

                foreach ($rawOptions as $optIdx => $opt) {
                    $optText = is_string($opt) ? $opt : ($opt['option_text'] ?? $opt['text'] ?? '');
                    $isCorrect = is_array($opt) ? (!empty($opt['is_correct']) || !empty($opt['isCorrect']) || $opt['is_correct'] === 1) : false;
                    if ($isCorrect) {
                        $correctCount++;
                    }
                    $sanitizedOptions[] = [
                        'option_text' => $optText,
                        'is_correct' => $isCorrect,
                        'order_number' => $optIdx + 1,
                    ];
                }

                if ($correctCount === 0) {
                    $report['errors'][] = "Question #{$qNum}: Missing correct answer (none of the options are marked as correct).";
                    $report['question_audit']['missing_correct_answer_count']++;
                    $issues[] = "Question #{$qNum}: Missing correct answer";
                }
            }

            // Explanation checking
            $explanation = $q['explanation'] ?? '';
            if (empty(trim((string)$explanation))) {
                $report['question_audit']['missing_explanation_count']++;
                $report['warnings'][] = "Question #{$qNum}: Explanation is empty (non-blocking).";
            }

            if ($index < 5) {
                $sanitizedQuestions[] = [
                    'order_number' => $q['order_number'] ?? $qNum,
                    'question_text' => $text,
                    'options_count' => count($rawOptions),
                    'points' => $points,
                    'has_explanation' => !empty(trim((string)$explanation)),
                ];
            }
        }

        $report['question_audit']['total_marks'] = $totalMarks;
        $report['question_audit']['issues'] = $issues;
        $report['questions_preview'] = $sanitizedQuestions;

        if (count($report['errors']) > 0) {
            $report['valid'] = false;
        }

        return $report;
    }

    public function previewUpdate(array $data)
    {
        $preview = [
            'to_update' => [],
            'conflicts' => [],
        ];
        
        $exams = $data['exams'] ?? (isset($data['exam']) ? [$data['exam']] : []);
        foreach ($exams as $examData) {
            $dbId = $examData['database_id'] ?? $examData['id'] ?? null;
            if (!$dbId) continue;
            
            $exam = Exam::with('questions.options')->find($dbId);
            if (!$exam) {
                $extId = $examData['external_id'] ?? ('ID: ' . $dbId);
                $preview['conflicts'][] = "Exam {$extId} not found in database.";
                continue;
            }
            
            $examUpdates = [];
            $newName = $examData['exam_title'] ?? $examData['name'] ?? $examData['title'] ?? null;
            if ($newName && $exam->exam_title !== $newName) {
                $examUpdates['exam_title'] = ['old' => $exam->exam_title, 'new' => $newName];
            }
            
            $questionUpdates = [];
            $questions = $examData['questions'] ?? [];
            foreach ($questions as $qData) {
                $qDbId = $qData['database_id'] ?? $qData['id'] ?? null;
                if (!$qDbId) continue;
                
                $question = $exam->questions->find($qDbId);
                if (!$question) {
                    $preview['conflicts'][] = "Question ID {$qDbId} not found in exam {$exam->id}.";
                    continue;
                }
                
                $qChanges = [];
                if (isset($qData['question_text']) && $question->question_text !== $qData['question_text']) {
                    $qChanges['question_text'] = ['old' => $question->question_text, 'new' => $qData['question_text']];
                }
                if (isset($qData['explanation']) && $question->explanation !== $qData['explanation']) {
                    $qChanges['explanation'] = ['old' => $question->explanation, 'new' => $qData['explanation']];
                }
                
                if (!empty($qChanges)) {
                    $questionUpdates[] = [
                        'id' => $question->id,
                        'changes' => $qChanges,
                    ];
                }
            }
            
            if (!empty($examUpdates) || !empty($questionUpdates)) {
                $preview['to_update'][] = [
                    'type' => 'exam',
                    'id' => $exam->id,
                    'exam_changes' => $examUpdates,
                    'question_changes' => $questionUpdates,
                ];
            }
        }
        
        return $preview;
    }

    public function applyUpdate(array $data)
    {
        return DB::transaction(function () use ($data) {
            $exams = $data['exams'] ?? (isset($data['exam']) ? [$data['exam']] : []);
            foreach ($exams as $examData) {
                $dbId = $examData['database_id'] ?? $examData['id'] ?? null;
                if (!$dbId) continue;
                $exam = Exam::findOrFail($dbId);

                $examUpdate = [];
                $newName = $examData['exam_title'] ?? $examData['name'] ?? $examData['title'] ?? null;
                if ($newName && $exam->exam_title !== $newName) {
                    $examUpdate['exam_title'] = $newName;
                }
                if (isset($examData['total_time'])) {
                    $examUpdate['total_time'] = (int)$examData['total_time'];
                }
                if (isset($examData['is_active'])) {
                    $examUpdate['is_active'] = (bool)$examData['is_active'];
                }

                if (!empty($examUpdate)) {
                    $exam->update($examUpdate);
                }

                $questions = $examData['questions'] ?? [];
                foreach ($questions as $qData) {
                    $qDbId = $qData['database_id'] ?? $qData['id'] ?? null;
                    if (!$qDbId) continue;
                    $question = $exam->questions()->find($qDbId);
                    if (!$question) continue;

                    $questionUpdate = [];
                    if (isset($qData['question_text'])) $questionUpdate['question_text'] = $qData['question_text'];
                    if (isset($qData['explanation'])) $questionUpdate['explanation'] = $qData['explanation'];
                    if (isset($qData['points'])) $questionUpdate['points'] = $qData['points'];
                    if (!empty($questionUpdate)) {
                        $question->update($questionUpdate);
                    }

                    $options = $qData['options'] ?? $qData['questionOptions'] ?? [];
                    foreach ($options as $oData) {
                        $oDbId = $oData['database_id'] ?? $oData['id'] ?? null;
                        if (!$oDbId) continue;
                        $option = $question->options()->find($oDbId);
                        if ($option) {
                            $optText = $oData['option_text'] ?? $oData['text'] ?? $option->option_text;
                            $isCorrect = isset($oData['is_correct']) ? (bool)$oData['is_correct'] : $option->is_correct;
                            $option->update([
                                'option_text' => $optText,
                                'is_correct' => $isCorrect,
                            ]);
                        }
                    }
                }
            }
            return true;
        });
    }

    /**
     * Create new exam with configured metadata and imported questions within a transaction.
     */
    public function createNewExam(array $data)
    {
        return DB::transaction(function () use ($data) {
            $examConfig = $data['exam'] ?? $data;
            
            // 1. Validate Category
            $categoryId = $examConfig['category_id'] ?? null;
            if (!$categoryId) {
                throw new \InvalidArgumentException('Exam category is required.');
            }
            $category = ExamCategory::find($categoryId);
            if (!$category) {
                throw new \InvalidArgumentException("Exam category ID {$categoryId} does not exist.");
            }

            // 2. Validate Department (if provided)
            $departmentId = $examConfig['department_id'] ?? null;
            if ($departmentId) {
                $dept = Department::find($departmentId);
                if (!$dept) {
                    throw new \InvalidArgumentException("Department ID {$departmentId} does not exist.");
                }
            } else {
                $departmentId = null;
            }

            // 3. Exam Title & Duration
            $title = trim($examConfig['exam_title'] ?? $examConfig['name'] ?? $examConfig['title'] ?? '');
            if (empty($title)) {
                throw new \InvalidArgumentException('Exam title is required.');
            }

            $totalTime = (int)($examConfig['total_time'] ?? $examConfig['duration_minutes'] ?? 60);
            if ($totalTime < 1) {
                throw new \InvalidArgumentException('Examination time must be at least 1 minute.');
            }

            // 4. Access type and publication status
            $isPremium = !empty($examConfig['is_premium']) || ($examConfig['audience'] ?? '') === 'premium';
            $audience = $examConfig['audience'] ?? ($isPremium ? 'premium' : 'public');
            $isActive = isset($examConfig['is_active']) ? (bool)$examConfig['is_active'] : false;
            $passingPercentage = isset($examConfig['passing_percentage']) ? max(0, min(100, (int)$examConfig['passing_percentage'])) : 50;

            // Real exam password check
            $password = $examConfig['password'] ?? null;
            if (!empty($category->is_real_exam) && empty($password)) {
                throw new \InvalidArgumentException('Real Exam category requires an access password.');
            }

            // Create Exam
            $exam = Exam::create([
                'exam_title' => $title,
                'description' => $examConfig['description'] ?? null,
                'category_id' => $categoryId,
                'department_id' => $departmentId,
                'course_id' => $examConfig['course_id'] ?? null,
                'academic_year' => $examConfig['academic_year'] ?? null,
                'total_time' => $totalTime,
                'passing_percentage' => $passingPercentage,
                'is_active' => $isActive,
                'is_premium' => $isPremium,
                'audience' => $audience,
                'password' => $password,
                'created_by' => auth()->id() ?? ($examConfig['created_by'] ?? null),
            ]);

            // Save Instructions if present
            if (!empty($examConfig['instructions']) && is_array($examConfig['instructions'])) {
                foreach ($examConfig['instructions'] as $idx => $instr) {
                    $content = is_string($instr) ? $instr : ($instr['content'] ?? '');
                    if (!empty(trim($content))) {
                        $exam->instructions()->create([
                            'content' => $content,
                            'type' => 'exam',
                            'order_index' => is_array($instr) ? ($instr['order_index'] ?? $idx) : $idx,
                            'is_active' => true,
                        ]);
                    }
                }
            }

            // 5. Questions and Options
            $rawQuestions = $this->extractQuestions($data);
            if (empty($rawQuestions)) {
                throw new \InvalidArgumentException('Cannot create exam: no questions provided in payload.');
            }

            $totalQuestionsCreated = 0;
            $totalMarks = 0;

            foreach ($rawQuestions as $index => $qData) {
                $qText = $qData['question_text'] ?? $qData['text'] ?? $qData['title'] ?? '';
                if (empty(trim((string)$qText))) {
                    throw new \InvalidArgumentException("Question #" . ($index + 1) . " is missing question_text.");
                }

                $points = isset($qData['points']) ? (float)$qData['points'] : (isset($qData['marks']) ? (float)$qData['marks'] : 1.0);
                if ($points <= 0) $points = 1.0;
                $totalMarks += $points;

                $orderNum = isset($qData['order_number']) ? (int)$qData['order_number'] : ($index + 1);

                $question = Question::create([
                    'question_text' => $qText,
                    'question_type' => $qData['question_type'] ?? $qData['type'] ?? 'multiple_choice',
                    'explanation' => $qData['explanation'] ?? '',
                    'bloom_level' => $qData['bloom_level'] ?? null,
                    'difficulty' => $qData['difficulty'] ?? 'medium',
                    'points' => $points,
                    'created_by' => auth()->id() ?? ($exam->created_by ?? 1),
                    'order_number' => $orderNum,
                    'exam_id' => $exam->id,
                ]);

                // Create options
                $rawOptions = $qData['options'] ?? $qData['questionOptions'] ?? $qData['question_options'] ?? [];
                if (!is_array($rawOptions) || count($rawOptions) === 0) {
                    throw new \InvalidArgumentException("Question #" . ($index + 1) . " has no options.");
                }

                $hasCorrect = false;
                foreach ($rawOptions as $optIdx => $oData) {
                    $optText = is_string($oData) ? $oData : ($oData['option_text'] ?? $oData['text'] ?? '');
                    $isCorrect = is_array($oData) ? (!empty($oData['is_correct']) || !empty($oData['isCorrect']) || $oData['is_correct'] === 1) : false;
                    if ($isCorrect) $hasCorrect = true;

                    $question->questionOptions()->create([
                        'option_label' => is_array($oData) ? ($oData['label'] ?? $oData['option_label'] ?? chr(65 + $optIdx)) : chr(65 + $optIdx),
                        'option_text' => $optText,
                        'is_correct' => $isCorrect,
                    ]);
                }

                if (!$hasCorrect) {
                    throw new \InvalidArgumentException("Question #" . ($index + 1) . " has no correct answer marked.");
                }

                $totalQuestionsCreated++;
            }

            return [
                'success' => true,
                'exam_id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category_id' => $exam->category_id,
                'category_name' => $category->name ?? $category->category_name ?? '',
                'total_questions_created' => $totalQuestionsCreated,
                'total_marks' => $totalMarks,
                'is_active' => $exam->is_active,
                'audience' => $exam->audience,
            ];
        });
    }
}
