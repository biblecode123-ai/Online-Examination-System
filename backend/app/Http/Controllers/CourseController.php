<?php

namespace App\Http\Controllers;

use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    /**
     * Get full curriculum tree for a course.
     *
     * GET /api/courses/{courseId}/curriculum
     *
     * @param  int  $courseId
     * @return JsonResponse
     */
    public function getCurriculum($courseId): JsonResponse
    {
        try {
            $course = Course::with([
                'chapters' => function ($query) {
                    $query->where('is_active', true)
                        ->orderBy('order_index');
                },
                'chapters.topics' => function ($query) {
                    $query->where('is_active', true);
                },
                'chapters.topics.subTopics' => function ($query) {
                    $query->where('is_active', true);
                },
            ])->findOrFail($courseId);

            return response()->json([
                'data' => [
                    'id' => $course->id,
                    'code' => $course->code,
                    'name' => $course->name,
                    'is_active' => $course->is_active,
                    'chapters' => $course->chapters->map(function ($chapter) {
                        return [
                            'id' => $chapter->id,
                            'name' => $chapter->name,
                            'order_index' => $chapter->order_index,
                            'description' => $chapter->description,
                            'learning_objectives' => $chapter->learning_objectives,
                            'is_active' => $chapter->is_active,
                            'topics' => $chapter->topics->map(function ($topic) {
                                return [
                                    'id' => $topic->id,
                                    'topic_name' => $topic->topic_name,
                                    'description' => $topic->description,
                                    'learning_objectives' => $topic->learning_objectives,
                                    'is_active' => $topic->is_active,
                                    'sub_topics' => $topic->subTopics->map(function ($subTopic) {
                                        return [
                                            'id' => $subTopic->id,
                                            'name' => $subTopic->name,
                                            'description' => $subTopic->description,
                                            'is_active' => $subTopic->is_active,
                                        ];
                                    }),
                                ];
                            }),
                        ];
                    }),
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('CourseController::getCurriculum error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load curriculum',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Get questions for a course.
     *
     * GET /api/courses/{id}/questions
     *
     * @param  int  $id
     * @param  Request  $request
     * @return JsonResponse
     */
    public function getQuestions($id, Request $request): JsonResponse
    {
        try {
            $course = Course::findOrFail($id);

            // Get all questions under: Course → Chapter → Topic → SubTopic → Question
            $chapterIds = $course->chapters()->pluck('id');
            $topicIds = \App\Models\Topic::whereIn('chapter_id', $chapterIds)->pluck('id');
            $subTopicIds = \App\Models\SubTopic::whereIn('topic_id', $topicIds)->pluck('id');

            $query = \App\Models\Question::whereIn('sub_topic_id', $subTopicIds)
                ->with(['subTopic.topic.chapter', 'options', 'createdBy']);

            // Apply additional filters
            if ($request->has('approved')) {
                $query->where('approved', $request->boolean('approved'));
            }

            if ($request->has('question_type')) {
                $query->where('question_type', $request->input('question_type'));
            }

            // Pagination
            $perPage = $request->input('per_page', 20);
            $questions = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return response()->json([
                'data' => $questions->items(),
                'meta' => [
                    'current_page' => $questions->currentPage(),
                    'per_page' => $questions->perPage(),
                    'total' => $questions->total(),
                    'last_page' => $questions->lastPage(),
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('CourseController::getQuestions error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load questions',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    public function getCourses(): JsonResponse
    {
        $courses = Course::all();
        return response()->json(['data' => $courses]);
    }

    public function getCourseByDepartment($departmentId): JsonResponse
    {
        $courses = Course::whereHas('departments', function ($query) use ($departmentId) {
            $query->where('departments.id', $departmentId);
        })->get();
        return response()->json(['data' => $courses]);
    }
}
