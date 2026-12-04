<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ApiResponseTrait;
use App\Models\Exam;
use Illuminate\Http\Request;

class ExamImportExportController extends Controller
{
    use ApiResponseTrait;

    /**
     * Helper to parse data from either multipart file upload or JSON payload.
     */
    private function parseInputData(Request $request): array
    {
        if ($request->hasFile('json_file')) {
            $content = file_get_contents($request->file('json_file')->getRealPath());
            $data = json_decode($content, true);
            if (!is_array($data)) {
                throw new \InvalidArgumentException('Uploaded file is not valid JSON.');
            }
            return $data;
        }

        if ($request->isJson() || $request->header('Content-Type') === 'application/json') {
            $data = $request->json()->all() ?: json_decode($request->getContent(), true);
            if (is_array($data)) {
                return $data;
            }
        }

        // Check if raw string or text field contains json
        if ($request->has('data')) {
            $val = $request->input('data');
            $data = is_string($val) ? json_decode($val, true) : $val;
            if (is_array($data)) return $data;
        }

        return $request->all();
    }

    /**
     * Preview update of existing exams.
     */
    public function previewUpdate(Request $request)
    {
        try {
            $data = $this->parseInputData($request);
            $service = new \App\Services\ExamImportService();
            return response()->json($service->previewUpdate($data));
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Apply update to existing exams.
     */
    public function applyUpdate(Request $request)
    {
        try {
            $data = $this->parseInputData($request);
            $service = new \App\Services\ExamImportService();
            $service->applyUpdate($data);
            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Validate new exam JSON before creation.
     */
    public function validateNew(Request $request)
    {
        try {
            $data = $this->parseInputData($request);
            $service = new \App\Services\ExamImportService();
            return response()->json($service->validatePayload($data));
        } catch (\Exception $e) {
            return response()->json([
                'valid' => false,
                'errors' => [$e->getMessage()],
            ], 200);
        }
    }

    /**
     * Create new exam from JSON with full administrator configuration.
     */
    public function createNew(Request $request)
    {
        try {
            $data = $this->parseInputData($request);

            // Merge any explicit form metadata fields passed alongside the file in multipart form data
            $overrides = [];
            $fields = [
                'exam_title', 'description', 'category_id', 'department_id',
                'course_id', 'academic_year', 'total_time', 'duration_minutes',
                'passing_percentage', 'is_active', 'is_premium', 'audience', 'password', 'instructions'
            ];
            foreach ($fields as $field) {
                if ($request->has($field) && $request->input($field) !== null && $request->input($field) !== '') {
                    $overrides[$field] = $request->input($field);
                }
            }

            if (!empty($overrides)) {
                if (isset($data['exam']) && is_array($data['exam'])) {
                    $data['exam'] = array_merge($data['exam'], $overrides);
                } else {
                    $data['exam'] = $overrides;
                }
            }

            $service = new \App\Services\ExamImportService();
            $result = $service->createNewExam($data);

            return response()->json($result, 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'message' => 'Failed to create exam from JSON: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export exams.
     */
    public function export(Request $request)
    {
        $examIds = $request->query('exam_ids');
        if (is_string($examIds)) {
            $examIds = explode(',', $examIds);
        }

        $departmentId = $request->query('department_id');

        $query = Exam::query();
        if (!empty($examIds) && is_array($examIds)) {
            $query->whereIn('id', array_filter(array_map('intval', $examIds)));
        }
        if (!empty($departmentId)) {
            $query->where('department_id', (int)$departmentId);
        }

        $exams = $query->with(['questions.questionOptions', 'category', 'department'])
            ->get();

        $exportData = [
            'schema_version' => '1.0',
            'exported_at' => now()->toISOString(),
            'total_exams' => $exams->count(),
            'exams' => $exams->map(function ($exam) {
                return [
                    'database_id' => $exam->id,
                    'external_id' => 'exam-' . $exam->id,
                    'exam_title' => $exam->exam_title,
                    'name' => $exam->exam_title,
                    'category_id' => $exam->category_id,
                    'category_name' => $exam->category?->name,
                    'department_id' => $exam->department_id,
                    'department_name' => $exam->department?->name,
                    'total_time' => $exam->total_time,
                    'passing_percentage' => $exam->passing_percentage,
                    'is_active' => (bool)$exam->is_active,
                    'is_premium' => (bool)$exam->is_premium,
                    'audience' => $exam->audience,
                    'academic_year' => $exam->academic_year,
                    'description' => $exam->description,
                    'questions' => $exam->questions->map(function ($question) {
                        return [
                            'database_id' => $question->id,
                            'external_id' => 'question-' . $question->id,
                            'question_text' => $question->question_text,
                            'question_type' => $question->question_type,
                            'points' => $question->pivot->points ?? $question->points ?? 1,
                            'marks' => $question->pivot->points ?? $question->points ?? 1,
                            'order_number' => $question->pivot->order_number ?? $question->order_number ?? 0,
                            'explanation' => $question->explanation,
                            'bloom_level' => $question->bloom_level,
                            'difficulty' => $question->difficulty,
                            'options' => $question->questionOptions->map(function ($option) {
                                return [
                                    'database_id' => $option->id,
                                    'external_id' => 'option-' . $option->id,
                                    'option_label' => $option->option_label,
                                    'label' => $option->option_label,
                                    'option_text' => $option->option_text,
                                    'text' => $option->option_text,
                                    'is_correct' => (bool)$option->is_correct,
                                ];
                            }),
                        ];
                    }),
                ];
            }),
        ];

        return response()->json($exportData);
    }
}
