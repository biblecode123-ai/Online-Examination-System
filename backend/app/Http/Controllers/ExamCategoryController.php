<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExamCategoryResource;
use App\Models\ExamCategory;
use App\Models\Exam;
use App\Models\Question;
use App\Models\ExamQuestion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\ExamAttempt;
use Illuminate\Support\Facades\Cache;

class ExamCategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        try {
            $source = $request->get('source_context');
            $perPage = $request->query('per_page', 10);
            $page = $request->query('page', 1);
            $cacheKey = 'exam_categories_index_' . ($source ?: 'default') . '_p' . $page . '_pp' . $perPage;

            $categories = Cache::remember($cacheKey, 300, function () use ($source, $perPage) {
                return ExamCategory::query()
                    ->when(!$source || $source === 'home' || $source === 'www', function ($query) {
                        $query->whereNotIn('slug', ['quiz', 'realexam', 'real-exam']);
                    })
                    ->withCount(['exams', 'exams as active_exams' => function ($query) {
                        $query->where('is_active', true);
                    }])
                    ->orderBy('name', 'asc')
                    ->paginate($perPage); // eager:ok
            });

            // Question count aggregation (cached separately)
            $questionCounts = Cache::remember('category_question_counts', 300, function () {
                return DB::table('exam_questions')
                    ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                    ->whereNull('exams.deleted_at')
                    ->select('exams.category_id', DB::raw('count(DISTINCT exam_questions.question_id) as total'))
                    ->groupBy('exams.category_id')
                    ->pluck('total', 'exams.category_id');
            });

            $categories->getCollection()->each(function ($category) use ($questionCounts) {
                $category->exam_count = $category->exams_count;
                $category->question_count = $questionCounts[$category->id] ?? 0;
            });

            return ExamCategoryResource::collection($categories)
                ->response()
                ->setCache(['public' => true, 'max_age' => 300, 's_maxage' => 300]);
        } catch (\Exception $e) {
            Log::error('ExamCategoryController::index critical error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Critical database error',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    /**
     * Resolve the current category based on the X-Source context.
     */
    public function current(Request $request): JsonResponse|ExamCategoryResource
    {
        $source = $request->get('source_context');
        
        if (!$source) {
            return response()->json([
                'success' => false,
                'message' => 'No source context found'
            ], 400);
        }

        $category = ExamCategory::where('slug', $source)->first();

        if (!$category) {
            return response()->json([
                'success' => false,
                'message' => "Category not found for source: {$source}"
            ], 404);
        }

        return new ExamCategoryResource($category);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return ExamCategoryResource|\Illuminate\Http\JsonResponse
     */
    public function store(Request $request): ExamCategoryResource|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:exam_categories,name',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Auto-generate slug from name, ensure uniqueness
        $slug = Str::slug($request->name);
        $originalSlug = $slug;
        $counter = 1;
        while (ExamCategory::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $counter++;
        }

        $category = ExamCategory::create([
            'name'        => $request->name,
            'slug'        => $slug,
            'description' => $request->description,
        ]);
        return new ExamCategoryResource($category);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return ExamCategoryResource
     */
    public function show($id): ExamCategoryResource
    {
        $category = is_numeric($id)
            ? ExamCategory::with(['topics', 'exams', 'departments'])->findOrFail($id)
            : ExamCategory::with(['topics', 'exams', 'departments'])->where('slug', $id)->firstOrFail();
            
        return new ExamCategoryResource($category);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return ExamCategoryResource|\Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): ExamCategoryResource|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255|unique:exam_categories,name,' . $id,
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $category = ExamCategory::findOrFail($id);

        $updateData = ['description' => $request->description ?? $category->description];

        if ($request->has('name') && $request->name !== $category->name) {
            $slug = Str::slug($request->name);
            $originalSlug = $slug;
            $counter = 1;
            while (ExamCategory::where('slug', $slug)->where('id', '!=', $id)->exists()) {
                $slug = $originalSlug . '-' . $counter++;
            }
            $updateData['name'] = $request->name;
            $updateData['slug'] = $slug;
        }

        $category->update($updateData);
        return new ExamCategoryResource($category);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id): JsonResponse
    {
        $category = ExamCategory::withCount('exams')->findOrFail($id);

        if ($category->exams_count > 0) {
            return response()->json([
                'success' => false,
                'message' => "Cannot delete category '{$category->name}' because it has {$category->exams_count} associated exams. Please delete or reassign the exams first."
            ], 422);
        }

        $category->delete();

        return response()->json(['message' => 'Exam category deleted successfully']);
    }

    /**
     * Activate an exam category.
     */
    public function activate($id): JsonResponse
    {
        $category = ExamCategory::findOrFail($id);
        $category->update(['is_active' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Exam category activated successfully',
            'data' => new ExamCategoryResource($category),
        ]);
    }

    /**
     * Deactivate an exam category.
     */
    public function deactivate($id): JsonResponse
    {
        $category = ExamCategory::findOrFail($id);
        $category->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Exam category deactivated successfully',
            'data' => new ExamCategoryResource($category),
        ]);
    }

    /**
     * Get categories with statistics.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getWithStatistics(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $categories = ExamCategory::withCount(['exams'])
            ->with(['exams' => function ($query) {
                $query->withCount('questions');
            }])
            ->paginate(10);

        return ExamCategoryResource::collection($categories);
    }

    /**
     * Get category by name.
     *
     * @param  string  $name
     * @return ExamCategoryResource
     */
    public function getByName($name): ExamCategoryResource
    {
        $category = ExamCategory::where('name', 'like', '%' . $name . '%')
            ->with(['topics', 'exams', 'departments'])
            ->firstOrFail();

        return new ExamCategoryResource($category);
    }

    /**
     * Get categories with their topics and question counts.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getWithTopicsAndQuestions(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $categories = ExamCategory::with(['topics' => function ($query) {
            $query->withCount('questions')
                  ->with(['questions' => function ($subQuery) {
                      $subQuery->select('id', 'question_text', 'topic_id', 'question_type');
                  }]);
        }])
        ->paginate(10);

        return ExamCategoryResource::collection($categories);
    }

    /**
     * Get categories with their exams and exam question counts.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getWithExamsAndQuestions(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $categories = ExamCategory::with(['exams' => function ($query) {
            $query->withCount('questions');
            // Remove selection of non-existent exam_id from questions table
            // In Many-to-Many, we don't select exam_id from the question itself
        }])
        ->paginate(10);

        return ExamCategoryResource::collection($categories);
    }

    /**
     * Get category overview for dashboard.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDashboardOverview(): JsonResponse
    {
        try {
            $totalCategories = ExamCategory::count();
            $categoriesWithExams = ExamCategory::has('exams')->count();
            
            $categories = ExamCategory::select('id', 'name', 'description')
                ->withCount('exams')
                ->orderBy('exams_count', 'desc')
                ->limit(10)
                ->get();

            return response()->json([
                'total_categories' => $totalCategories,
                'categories_with_exams' => $categoriesWithExams,
                'top_categories' => $categories,
            ]);
        } catch (\Exception $e) {
            Log::error('ExamCategoryController::getDashboardOverview error: ' . $e->getMessage());
            return response()->json([
                'total_categories' => 0,
                'categories_with_exams' => 0,
                'top_categories' => [],
            ]);
        }
    }

    /**
     * Search categories by name or description.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function search(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categories = ExamCategory::where('name', 'like', '%' . $request->input('query') . '%')
            ->orWhere('description', 'like', '%' . $request->input('query') . '%')
            ->with(['topics', 'exams', 'departments'])
            ->paginate(10);

        return ExamCategoryResource::collection($categories);
    }

    /**
     * Get categories that have available exams.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function getWithAvailableExams(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $categories = ExamCategory::whereHas('exams')
            ->with(['exams' => function ($query) {
                $query->whereNull('deleted_at')
                      ->withCount('questions');
            }])
            ->paginate(10);

        return ExamCategoryResource::collection($categories);
    }

    /**
     * Get the top 3 most attempted exam categories.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPopular(): JsonResponse
    {
        try {
            $popular = Cache::remember('popular_categories', 300, function () {
                return ExamCategory::select([
                        'exam_categories.id',
                        'exam_categories.name',
                        'exam_categories.slug',
                        'exam_categories.description',
                        DB::raw('COUNT(DISTINCT exam_attempts.id) as attempt_count'),
                        DB::raw('COUNT(DISTINCT exams.id) as exam_count'),
                    ])
                    ->join('exams', 'exams.category_id', '=', 'exam_categories.id')
                    ->join('exam_attempts', 'exam_attempts.exam_id', '=', 'exams.id')
                    ->whereNull('exams.deleted_at')
                    ->whereNull('exam_attempts.deleted_at')
                    ->groupBy('exam_categories.id', 'exam_categories.name', 'exam_categories.slug', 'exam_categories.description')
                    ->orderBy('attempt_count', 'desc')
                    ->limit(3)
                    ->get();
            });

            // Attach total question count per category (cached separately)
            $questionCounts = Cache::remember('category_question_counts', 300, function () {
                return DB::table('exam_questions')
                    ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                    ->whereNull('exams.deleted_at')
                    ->select('exams.category_id', DB::raw('count(DISTINCT exam_questions.question_id) as total_questions'))
                    ->groupBy('exams.category_id')
                    ->pluck('total_questions', 'exams.category_id');
            });

            $popular->each(function ($cat) use ($questionCounts) {
                $cat->total_questions = $questionCounts[$cat->id] ?? 0;
            });

            return response()->json([
                'success' => true,
                'data' => $popular,
            ])->setCache(['public' => true, 'max_age' => 300, 's_maxage' => 300]);
        } catch (\Exception $e) {
            Log::error('ExamCategoryController::getPopular error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load popular categories',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
                'data' => [],
            ], 500);
        }
    }

    /**
     * Get category performance statistics.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPerformanceStatistics($id): JsonResponse
    {
        $category = ExamCategory::findOrFail($id);
        
        $totalExams = $category->exams()->count();
        $totalTopics = $category->topics()->count();
        $totalQuestions = $category->topics()->withCount('questions')->get()->sum('questions_count');
        
        $examAttempts = ExamAttempt::whereHas('exam', function ($query) use ($id) {
            $query->where('category_id', $id);
        })->count();

        return response()->json([
            'category' => new ExamCategoryResource($category),
            'total_exams' => $totalExams,
            'total_topics' => $totalTopics,
            'total_questions' => $totalQuestions,
            'exam_attempts' => $examAttempts,
            'average_questions_per_topic' => $totalTopics > 0 ? round($totalQuestions / $totalTopics, 2) : 0,
            'average_questions_per_exam' => $totalExams > 0 ? round($totalQuestions / $totalExams, 2) : 0,
        ]);
    }

    /**
     * Test endpoint to verify database connection and data
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function testEndpoint()
    {
        try {
            Log::info('testEndpoint called');
            
            // Test basic database connection
            $categoryCount = ExamCategory::count();
            $examCount = Exam::count();
            $questionCount = Question::count();
            $examQuestionCount = ExamQuestion::count();
            
            Log::info("Database counts: categories={$categoryCount}, exams={$examCount}, questions={$questionCount}, exam_questions={$examQuestionCount}");
            
            return response()->json([
                'success' => true,
                'message' => 'Database connection successful',
                'data' => [
                    'categories' => $categoryCount,
                    'exams' => $examCount,
                    'questions' => $questionCount,
                    'exam_questions' => $examQuestionCount,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('testEndpoint error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get per-category distribution: exam count + total question count.
     * Used by the Admin Dashboard "Exam & Question Distribution" table.
     * Includes nested exams for the expanded view.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getCategoryDistribution(): JsonResponse
    {
        try {
            $categories = ExamCategory::select('id', 'name', 'description', 'slug')->paginate(10); // eager:ok
            
            // Fetch total question counts per category for the summary
            $categoryQuestionCounts = collect();
            try {
                // Try many-to-many (via exam_questions)
                $categoryQuestionCounts = DB::table('exam_questions')
                    ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                    ->whereNull('exams.deleted_at')
                    ->select('exams.category_id', DB::raw('count(DISTINCT exam_questions.question_id) as total'))
                    ->groupBy('exams.category_id')
                    ->pluck('total', 'exams.category_id');
                
                // If many-to-many returned nothing, fall back to a pivot-based query
                if ($categoryQuestionCounts->isEmpty()) {
                    $categoryQuestionCounts = DB::table('questions')
                        ->join('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
                        ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
                        ->whereNull('exams.deleted_at')
                        ->select('exams.category_id', DB::raw('count(DISTINCT questions.id) as total'))
                        ->groupBy('exams.category_id')
                        ->pluck('total', 'exams.category_id');
                }
            } catch (\Exception $e) {
                Log::warning('Distribution question count aggregation failed: ' . $e->getMessage());
            }

            // Fetch exams with their individual question counts
            $categories->load(['exams' => function ($query) {
                $query->withCount('questions');
            }]);
            
            // Return empty array if no categories exist
            if ($categories->isEmpty()) {
                return response()->json([
                    'success' => true,
                    'data'    => [],
                    'message' => 'No categories found'
                ]);
            }

            $categories->getCollection()->transform(function ($category) use ($categoryQuestionCounts) {
                return [
                    'id'              => $category->id,
                    'name'            => $category->name ?? 'Unnamed',
                    'exam_count'      => $category->exams->count(),
                    'question_count'  => $categoryQuestionCounts[$category->id] ?? 0,
                    'resource_status' => 'Stable',
                    'exams'           => $category->exams->map(function ($exam) {
                        return [
                            'id'             => $exam->id,
                            'exam_title'     => $exam->exam_title ?? 'Unnamed Exam',
                            'question_count' => $exam->questions_count ?? 0,
                        ];
                    })->toArray(),
                ];
            });
            
            return response()->json($categories);
        } catch (\Exception $e) {
            Log::error('getCategoryDistribution error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load category distribution',
                'error'   => config('app.debug') ? $e->getMessage() : 'Server error',
                'data'    => []
            ], 500);
        }
    }

    /**
     * Get all categories with total exam counts and total question counts.
     *
     * @return JsonResponse
     */
    public function getSummary(): JsonResponse
    {
        $categories = ExamCategory::withCount(['exams', 'questions'])->paginate(10); // eager:ok

        $categories->getCollection()->transform(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'description' => $category->description,
                'total_exams' => $category->exams_count,
                'total_questions' => $category->questions_count,
            ];
        });

        return response()->json($categories);
    }

    /**
     * Get exams by category ID.
     *
     * @param  int  $id
     * @return JsonResponse
     */
    public function getExams($id): JsonResponse
    {
        try {
            // Find category by ID or slug
            $category = is_numeric($id) 
                ? ExamCategory::find($id) 
                : ExamCategory::where('slug', $id)->first();

            if (!$category) {
                return response()->json([
                    'success' => false,
                    'message' => 'Category not found',
                ], 404);
            }

            $id = $category->id;

            $exams = Exam::where('category_id', $id)
                ->with(['category', 'createdBy'])
                ->withCount('questions')
                ->orderBy('exam_title', 'asc')
                ->paginate(10);

            return response()->json([
                'success' => true,
                'category' => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'description' => $category->description,
                ],
                'data' => $exams->items(),
                'pagination' => [
                    'current_page' => $exams->currentPage(),
                    'per_page' => $exams->perPage(),
                    'total' => $exams->total(),
                    'total_pages' => $exams->lastPage(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('ExamCategoryController::getExams error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to load exams for category',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
                'data' => [],
            ], 500);
        }
    }
}
