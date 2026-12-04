<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ExamExportController extends Controller
{
    public function export(Request $request): JsonResponse
    {
        // TODO: Validate permissions
        
        $validated = $request->validate([
            'exam_ids' => 'sometimes|array',
            'department_id' => 'sometimes|integer',
        ]);

        $query = Exam::query();

        if ($request->has('exam_ids')) {
            $query->whereIn('id', $validated['exam_ids']);
        }

        if ($request->has('department_id')) {
            $query->where('department_id', $validated['department_id']);
        }

        $exams = $query->with(['questions.questionOptions', 'category'])->get();

        $data = $exams->map(function ($exam) {
            return [
                'schema_version' => '1.0',
                'operation' => 'update_existing',
                'exam' => [
                    'id' => $exam->id,
                    'title' => $exam->exam_title,
                    'department_id' => $exam->department_id,
                    'course_id' => $exam->course_id,
                    'category_id' => $exam->category_id,
                    'total_time' => $exam->total_time,
                    'is_active' => $exam->is_active,
                ],
                'questions' => $exam->questions->map(function ($question) {
                    return [
                        'id' => $question->id,
                        'order_number' => $question->pivot->order_number,
                        'type' => $question->question_type,
                        'question_text' => $question->question_text,
                        'options' => $question->questionOptions->map(function ($option) {
                            return [
                                'id' => $option->id,
                                'label' => $option->label,
                                'text' => $option->text,
                                'is_correct' => (bool)$option->is_correct,
                            ];
                        }),
                        'explanation' => $question->explanation,
                        'bloom_level' => $question->bloom_level,
                        'difficulty' => $question->difficulty,
                        'marks' => $question->points,
                    ];
                }),
            ];
        });

        return response()->json($data);
    }
}
