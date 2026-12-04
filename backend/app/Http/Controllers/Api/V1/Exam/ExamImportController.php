<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExamImportController extends Controller
{
    public function import(Request $request)
    {
        $validated = $request->validate([
            'operation' => 'required|in:update_existing,create_new',
            'exam' => 'required|array',
            'questions' => 'required|array',
        ]);

        return DB::transaction(function () use ($validated) {
            if ($validated['operation'] === 'update_existing') {
                return $this->updateExisting($validated['exam'], $validated['questions']);
            }
            if ($validated['operation'] === 'create_new') {
                return $this->createNew($validated['exam'], $validated['questions']);
            }
            return response()->json(['message' => 'Invalid operation'], 422);
        });
    }

    private function createNew(array $examData, array $questionsData)
    {
        $exam = Exam::create([
            'exam_title' => $examData['title'],
            'department_id' => $examData['department_id'],
            'course_id' => $examData['course_id'],
            'category_id' => $examData['category_id'],
            'total_time' => $examData['total_time'],
            'is_active' => $examData['is_active'],
            'created_by' => auth()->id(),
        ]);

        foreach ($questionsData as $qData) {
            $question = $exam->questions()->create([
                'question_text' => $qData['question_text'],
                'question_type' => $qData['type'],
                'explanation' => $qData['explanation'],
                'bloom_level' => $qData['bloom_level'],
                'difficulty' => $qData['difficulty'],
                'points' => $qData['marks'],
                'created_by' => auth()->id(),
                'topic_id' => $qData['topic_id'] ?? null,
            ]);

            foreach ($qData['options'] as $oData) {
                $question->questionOptions()->create([
                    'label' => $oData['label'],
                    'text' => $oData['text'],
                    'is_correct' => $oData['is_correct'],
                ]);
            }
        }

        return response()->json(['message' => 'Exam created successfully', 'exam_id' => $exam->id], 201);
    }

    private function updateExisting(array $examData, array $questionsData)
    {
        $exam = Exam::findOrFail($examData['id']);
        $exam->update([
            'exam_title' => $examData['title'],
            'total_time' => $examData['total_time'],
            'is_active' => $examData['is_active'],
        ]);

        foreach ($questionsData as $qData) {
            $question = Question::findOrFail($qData['id']);
            
            // Verify parent exam
            if ($question->exam_id != $exam->id) {
                return response()->json(['error' => "Question {$qData['id']} does not belong to exam {$exam->id}"], 422);
            }

            $question->update([
                'question_text' => $qData['question_text'],
                'explanation' => $qData['explanation'],
                'bloom_level' => $qData['bloom_level'],
                'difficulty' => $qData['difficulty'],
                'points' => $qData['marks'],
            ]);

            foreach ($qData['options'] as $oData) {
                $option = QuestionOption::findOrFail($oData['id']);
                $option->update([
                    'text' => $oData['text'],
                    'is_correct' => $oData['is_correct'],
                ]);
            }
        }

        return response()->json(['message' => 'Exam updated successfully']);
    }
}
