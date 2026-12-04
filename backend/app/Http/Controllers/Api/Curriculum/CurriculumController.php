<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\SubTopic;
use App\Models\Region;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CurriculumController extends Controller
{
    public function curricula(int $departmentId): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function showCurriculum(int $id): JsonResponse
    {
        return response()->json(['data' => null]);
    }

    public function storeCurriculum(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Not implemented'], 501);
    }

    public function updateCurriculum(Request $request, int $id): JsonResponse
    {
        return response()->json(['message' => 'Not implemented'], 501);
    }

    public function destroyCurriculum(int $id): JsonResponse
    {
        return response()->json(['message' => 'Not implemented'], 501);
    }

    public function courses(int $curriculumId): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function courseAnalytics(int $courseId): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function tree(int $departmentId, Request $request): JsonResponse
    {
        $query = Course::whereHas('departments', fn($q) => $q->where('departments.id', $departmentId))
            ->with(['chapters' => fn($q) => $q->with('topics.subTopics')->orderBy('order_index')]);

        if ($request->filled('region_id')) {
            $query->where('region_id', $request->integer('region_id'));
        } elseif ($request->filled('region')) {
            $region = Region::where('name', $request->region)
                ->orWhere('slug', $request->region)
                ->first();
            if ($region) {
                $query->where('region_id', $region->id);
            }
        }

        $courses = $query->get();

        return response()->json(['data' => $courses]);
    }

    public function showCourse(int $id): JsonResponse
    {
        $course = Course::with([
            'chapters' => fn($q) => $q->withCount(['topics', 'questions'])->orderBy('order_index'),
            'departments.college',
        ])->findOrFail($id);

        $dept = $course->departments->first();
        $data = [
            'id' => $course->id,
            'name' => $course->name,
            'code' => $course->code,
            'college_id' => $dept?->college?->id,
            'college_name' => $dept?->college?->name,
            'department_id' => $dept?->id,
            'department_name' => $dept?->name,
            'description' => $course->description ?? '',
            'credits' => $course->credit_hours ?? 0,
            'credit_hours' => $course->credit_hours ?? 0,
            'is_active' => $course->is_active,
            'created_at' => $course->created_at,
            'updated_at' => $course->updated_at,
            'chapters' => $course->chapters,
        ];

        return response()->json(['data' => ['data' => $data]]);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => 'nullable|string|max:20',
            'name' => 'required|string|max:255',
            'credit_hours' => 'nullable|integer|min:1|max:20',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $course = Course::create($validated);

        if ($request->has('department_ids')) {
            $course->departments()->sync($request->department_ids);
        } elseif ($request->has('department_id')) {
            $course->departments()->sync([$request->department_id]);
        }

        return response()->json(['data' => $course, 'success' => true], 201);
    }

    public function updateCourse(Request $request, int $id): JsonResponse
    {
        $course = Course::findOrFail($id);

        $validated = $request->validate([
            'code' => 'nullable|string|max:20',
            'name' => 'sometimes|string|max:255',
            'credit_hours' => 'nullable|integer|min:1|max:20',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $course->update($validated);

        if ($request->has('department_ids')) {
            $course->departments()->sync($request->department_ids);
        } elseif ($request->has('department_id')) {
            $course->departments()->sync([$request->department_id]);
        }

        return response()->json(['data' => $course, 'success' => true]);
    }

    public function destroyCourse(int $id): JsonResponse
    {
        Course::findOrFail($id)->delete();
        return response()->json(['message' => 'Course deleted', 'success' => true]);
    }

    public function chapters(int $courseId): JsonResponse
    {
        $chapters = Chapter::where('course_id', $courseId)
            ->withCount(['topics', 'questions'])
            ->orderBy('order_index')
            ->get();

        return response()->json(['data' => $chapters]);
    }

    public function showChapter(int $id): JsonResponse
    {
        $chapter = Chapter::with([
            'topics' => fn($q) => $q->withCount('questions')->with('subTopics'),
            'course',
        ])->findOrFail($id);

        return response()->json(['data' => $chapter]);
    }

    public function storeChapter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => 'required|exists:courses,id',
            'name' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $chapter = Chapter::create($validated);
        return response()->json(['data' => $chapter], 201);
    }

    public function updateChapter(Request $request, int $id): JsonResponse
    {
        $chapter = Chapter::findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'nullable|boolean',
        ]);

        $chapter->update($validated);
        return response()->json(['data' => $chapter]);
    }

    public function destroyChapter(int $id): JsonResponse
    {
        Chapter::findOrFail($id)->delete();
        return response()->json(['message' => 'Chapter deleted']);
    }

    public function chapterTopics(int $chapterId): JsonResponse
    {
        $topics = Topic::where('chapter_id', $chapterId)
            ->withCount('questions')
            ->with('subTopics')
            ->orderBy('order_index')
            ->orderBy('topic_name')
            ->get();

        return response()->json(['data' => $topics]);
    }

    public function topicSubTopics(int $topicId): JsonResponse
    {
        $subTopics = SubTopic::where('topic_id', $topicId)
            ->withCount('questions')
            ->orderBy('order_index')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $subTopics]);
    }

    public function showTopic(int $id): JsonResponse
    {
        $topic = Topic::with('subTopics')->findOrFail($id);
        return response()->json(['data' => $topic]);
    }

    public function storeTopic(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chapter_id' => 'required|exists:chapters,id',
            'name' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $topic = Topic::create([
            'chapter_id' => $validated['chapter_id'],
            'topic_name' => $validated['name'],
            'order_index' => $validated['order_index'] ?? 0,
            'description' => $validated['description'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json(['data' => $topic], 201);
    }

    public function updateTopic(Request $request, int $id): JsonResponse
    {
        $topic = Topic::findOrFail($id);
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
        ]);

        $updateData = [];
        if (isset($validated['name'])) $updateData['topic_name'] = $validated['name'];
        if (isset($validated['order_index'])) $updateData['order_index'] = $validated['order_index'];
        if (isset($validated['description'])) $updateData['description'] = $validated['description'];
        if (isset($validated['is_active'])) $updateData['is_active'] = $validated['is_active'];

        $topic->update($updateData);
        return response()->json(['data' => $topic]);
    }

    public function destroyTopic(int $id): JsonResponse
    {
        Topic::findOrFail($id)->delete();
        return response()->json(['message' => 'Topic deleted']);
    }

    public function showSubTopic(int $id): JsonResponse
    {
        $subTopic = SubTopic::findOrFail($id);
        return response()->json(['data' => $subTopic]);
    }

    public function storeSubTopic(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'topic_id' => 'required|exists:topics,id',
            'name' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $subTopic = SubTopic::create($validated);
        return response()->json(['data' => $subTopic], 201);
    }

    public function updateSubTopic(Request $request, int $id): JsonResponse
    {
        $subTopic = SubTopic::findOrFail($id);
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);

        $subTopic->update($validated);
        return response()->json(['data' => $subTopic]);
    }

    public function destroySubTopic(int $id): JsonResponse
    {
        SubTopic::findOrFail($id)->delete();
        return response()->json(['message' => 'SubTopic deleted']);
    }

    public function departmentCourses(int $departmentId, Request $request): JsonResponse
    {
        $query = Course::whereHas('departments', fn($q) => $q->where('departments.id', $departmentId))
            ->with(['chapters', 'departments.college']);

        if ($request->filled('region_id')) {
            $query->where('region_id', $request->integer('region_id'));
        } elseif ($request->filled('region')) {
            $region = Region::where('name', $request->region)
                ->orWhere('slug', $request->region)
                ->first();
            if ($region) {
                $query->where('region_id', $region->id);
            }
        }

        $courses = $query->get()
            ->map(function ($course) {
                $dept = $course->departments->first();
                return [
                    'id' => $course->id,
                    'name' => $course->name,
                    'code' => $course->code,
                    'college_id' => $dept?->college?->id,
                    'college_name' => $dept?->college?->name,
                    'department_id' => $dept?->id,
                    'department_name' => $dept?->name,
                    'description' => $course->description ?? '',
                    'credits' => $course->credit_hours ?? 0,
                    'credit_hours' => $course->credit_hours ?? 0,
                    'is_active' => $course->is_active,
                    'created_at' => $course->created_at,
                    'updated_at' => $course->updated_at,
                ];
            });

        return response()->json(['data' => $courses]);
    }
}
