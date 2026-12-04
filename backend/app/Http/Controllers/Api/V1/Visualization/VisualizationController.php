<?php

namespace App\Http\Controllers\Api\V1\Visualization;

use App\Http\Controllers\Api\V1\BaseController;
use App\Jobs\GenerateVisualizationJob;
use App\Models\Question;
use App\Models\SourceDocument;
use App\Services\AIImport\VisualizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VisualizationController extends BaseController
{
    public function getByQuestion(int $id): JsonResponse
    {
        try {
            $question = Question::with(['options', 'topic', 'chapter', 'course', 'questionVisualization'])
                ->findOrFail($id);

            $visualization = $question->questionVisualization;

            if (!$visualization) {
                return $this->successResponse([
                    'id' => $question->id,
                    'visualization_generated' => false,
                    'visualization' => null,
                ]);
            }

            return $this->successResponse([
                'id' => $question->id,
                'visualization_generated' => $question->visualization_generated,
                'visualization' => $visualization->toArray(),
            ]);
        } catch (\Throwable $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    public function generateForQuestion(int $id): JsonResponse
    {
        try {
            $question = Question::with(['options', 'topic', 'chapter', 'course'])
                ->findOrFail($id);

            $service = (new VisualizationService())
                ->setUserContext(auth()->id());
            $visualization = $service->generateForQuestion($question);

            return $this->successResponse($visualization, 'Visualization generated successfully');
        } catch (\RuntimeException $e) {
            // AI service not configured or API key missing — return 503
            return $this->errorResponse('AI service unavailable: ' . $e->getMessage(), 503);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to generate visualization', $e);
        }
    }

    public function regenerateForQuestion(int $id): JsonResponse
    {
        try {
            $question = Question::with(['options', 'topic', 'chapter', 'course'])
                ->findOrFail($id);

            $service = (new VisualizationService())
                ->setUserContext(auth()->id());
            $visualization = $service->generateForQuestion($question, force: true);

            return $this->successResponse($visualization, 'Visualization regenerated successfully');
        } catch (\RuntimeException $e) {
            return $this->errorResponse('AI service unavailable: ' . $e->getMessage(), 503);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to regenerate visualization', $e);
        }
    }

    public function deleteForQuestion(int $id): JsonResponse
    {
        try {
            $question = Question::findOrFail($id);

            $service = new VisualizationService();
            $deleted = $service->deleteForQuestion($question);

            if (!$deleted) {
                return $this->notFoundResponse('No visualization found for this question');
            }

            return $this->noContentResponse('Visualization deleted successfully');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to delete visualization', $e);
        }
    }

    public function batchGenerate(Request $request): JsonResponse
    {
        $request->validate([
            'question_ids' => 'required|array|max:50',
            'question_ids.*' => 'integer|exists:questions,id',
            'async' => 'nullable|boolean',
        ]);

        $questionIds = $request->input('question_ids');
        $async = $request->boolean('async', false);

        if ($async) {
            foreach ($questionIds as $questionId) {
                GenerateVisualizationJob::dispatch($questionId);
            }
            return $this->acceptedResponse(null, 'Visualization generation queued for ' . count($questionIds) . ' questions');
        }

        $questions = Question::with(['options', 'topic', 'chapter', 'course'])
            ->whereIn('id', $questionIds)
            ->get();

        $service = (new VisualizationService())
            ->setUserContext(auth()->id());
        $results = $service->generateForQuestions($questions->all());

        return $this->successResponse($results, 'Batch visualization complete');
    }

    public function generateForExam(int $examId, Request $request): JsonResponse
    {
        $async = $request->boolean('async', true);

        $service = (new VisualizationService())
            ->setUserContext(auth()->id());
        $result = $service->generateForExam($examId, $async);

        if ($async) {
            return $this->acceptedResponse($result, $result['message']);
        }

        return $this->successResponse($result, 'Exam visualization complete');
    }

    public function generateForChapter(int $chapterId, Request $request): JsonResponse
    {
        $async = $request->boolean('async', true);

        $service = (new VisualizationService())
            ->setUserContext(auth()->id());
        $result = $service->generateForChapter($chapterId, $async);

        if ($async) {
            return $this->acceptedResponse($result, $result['message']);
        }

        return $this->successResponse($result, 'Chapter visualization complete');
    }

    public function generateForSubject(int $courseId, Request $request): JsonResponse
    {
        $async = $request->boolean('async', true);

        $service = (new VisualizationService())
            ->setUserContext(auth()->id());
        $result = $service->generateForSubject($courseId, $async);

        if ($async) {
            return $this->acceptedResponse($result, $result['message']);
        }

        return $this->successResponse($result, 'Subject visualization complete');
    }

    public function generateForImport(int $documentId): JsonResponse
    {
        try {
            $document = SourceDocument::findOrFail($documentId);

            $questions = Question::whereHas('exams', function ($query) use ($document) {
                $query->whereIn('exam_id', $document->settings['exam_id'] ?? []);
            })->where('visualization_generated', false)
              ->with(['options', 'topic', 'chapter', 'course'])
              ->limit(50)
              ->get();

            if ($questions->isEmpty()) {
                $questions = Question::where('visualization_generated', false)
                    ->where('created_by', auth()->id())
                    ->with(['options', 'topic', 'chapter', 'course'])
                    ->limit(50)
                    ->get();
            }

            foreach ($questions as $question) {
                GenerateVisualizationJob::dispatch($question->id);
            }

            return $this->acceptedResponse(null, 'Visualization generation queued for ' . $questions->count() . ' imported questions');
        } catch (\Throwable $e) {
            return $this->serverErrorResponse('Failed to queue visualization for import', $e);
        }
    }

    protected function acceptedResponse($data = null, string $message = 'Accepted'): JsonResponse
    {
        return $this->successResponse($data, $message, 202);
    }
}
