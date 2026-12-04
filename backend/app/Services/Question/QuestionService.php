<?php

namespace App\Services\Question;

use App\Models\Exam;
use App\Models\MatchingPair;
use App\Models\Milestone;
use App\Models\Question;
use App\Models\QuestionImage;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Services\AIAutoFillService;
use App\Services\ImageService;
use App\Services\QuestionImprovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class QuestionService
{
    protected ImageService $imageService;
    protected AIAutoFillService $aiAutoFillService;
    protected QuestionImprovementService $questionImprovementService;

    public function __construct(
        ImageService $imageService,
        AIAutoFillService $aiAutoFillService,
        QuestionImprovementService $questionImprovementService
    ) {
        $this->imageService = $imageService;
        $this->aiAutoFillService = $aiAutoFillService;
        $this->questionImprovementService = $questionImprovementService;
    }

    public function getPaginated(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function findById(int $id): Question
    {
        return Question::with(['topic', 'options', 'createdBy', 'images', 'questionStats'])->findOrFail($id);
    }

    public function create(array $data, array $images = null, array $matchingPairs = null, array $options = null, int $userId = null): Question
    {
        return DB::transaction(function () use ($data, $images, $matchingPairs, $options, $userId) {
            if (empty($data['created_by']) && $userId) {
                $data['created_by'] = $userId;
            }

            // Resolve a topic name (string) to a topic_id when no topic_id is provided.
            // This supports clients (e.g. Excel bulk import) that send a topic name.
            if (empty($data['topic_id']) && !empty($data['topic'])) {
                $topicName = is_string($data['topic']) ? trim($data['topic']) : '';
                if ($topicName !== '') {
                    $topic = Topic::firstOrCreate(
                        ['topic_name' => $topicName],
                        ['subject' => null, 'description' => null, 'is_active' => true]
                    );
                    $data['topic_id'] = $topic->id;
                }
                unset($data['topic']);
            }

            if (!isset($data['order_number']) && isset($data['exam_id'])) {
                $data['order_number'] = DB::table('exam_questions')
                    ->where('exam_id', $data['exam_id'])
                    ->max('order_number') + 1;
            }

            if (isset($data['question_image']) && strpos($data['question_image'], 'data:image') === 0) {
                $data['question_image'] = $this->decodeBase64Image($data['question_image']);
            }

            $question = Question::create($data);

            $this->incrementMilestone($question->created_by, 'questions');

            if ($data['question_type'] === 'matching' && $matchingPairs) {
                foreach ($matchingPairs as $pair) {
                    MatchingPair::create([
                        'question_id' => $question->id,
                        'left_item' => $pair['left_item'],
                        'right_item' => $pair['right_item'],
                    ]);
                }
            }

            if ($options) {
                foreach ($options as $option) {
                    QuestionOption::create([
                        'question_id' => $question->id,
                        'option_text' => $option['option_text'],
                        'is_correct' => $option['is_correct'],
                    ]);
                }
            }

            if ($images) {
                foreach ($images as $index => $image) {
                    if ($image instanceof \Illuminate\Http\UploadedFile) {
                        $path = $this->imageService->uploadQuestionImage($image, $question->id);
                        QuestionImage::create([
                            'question_id' => $question->id,
                            'image_url' => $path,
                            'sort_order' => $index,
                        ]);
                    }
                }
            }

            $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'passage']);

            return $question;
        });
    }

    public function update(Question $question, array $data, array $matchingPairs = null, array $options = null): Question
    {
        return DB::transaction(function () use ($question, $data, $matchingPairs, $options) {
            if (isset($data['question_image']) && strpos($data['question_image'], 'data:image') === 0) {
                $data['question_image'] = $this->decodeBase64Image($data['question_image'], $question->question_image);
            }

            $question->update($data);

            if ($matchingPairs !== null) {
                $question->matchingPairs()->delete();
                foreach ($matchingPairs as $pair) {
                    MatchingPair::create([
                        'question_id' => $question->id,
                        'left_item' => $pair['left_item'],
                        'right_item' => $pair['right_item'],
                    ]);
                }
            }

            if ($options !== null) {
                $question->options()->delete();
                foreach ($options as $option) {
                    QuestionOption::create([
                        'question_id' => $question->id,
                        'option_text' => $option['option_text'],
                        'is_correct' => $option['is_correct'],
                    ]);
                }
            }

            $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'matchingPairs', 'passage']);

            return $question;
        });
    }

    public function delete(Question $question): bool
    {
        return $question->delete();
    }

    public function getByTopic(int $topicId, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('topic_id', $topicId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getByType(string $type, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('question_type', $type)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getApproved(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('approved', true)
            ->whereHas('exams')
            ->with(['topic', 'options', 'createdBy', 'exam'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getPending(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('approved', false)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getByCreator(int $creatorId, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('created_by', $creatorId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function search(string $query, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::where('question_text', 'like', '%' . $query . '%')
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getWithOptions(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::with(['topic', 'options', 'createdBy'])
            ->whereHas('options')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getWithoutOptions(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return Question::with(['topic', 'createdBy'])
            ->whereDoesntHave('options')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getStatistics(): array
    {
        $totalQuestions = Question::count();
        $approvedQuestions = Question::where('approved', true)->count();
        $pendingQuestions = Question::where('approved', false)->count();

        $questionsByType = Question::select('question_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('question_type')
            ->get();

        $questionsByTopic = Question::select('topic_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['topic:id,subject,topic_name'])
            ->groupBy('topic_id')
            ->get();

        $questionsByCreator = Question::select('created_by')
            ->selectRaw('COUNT(*) as count')
            ->with(['creator:id,name'])
            ->groupBy('created_by')
            ->get();

        return [
            'total_questions' => $totalQuestions,
            'approved_questions' => $approvedQuestions,
            'pending_questions' => $pendingQuestions,
            'approval_rate' => $totalQuestions > 0 ? round(($approvedQuestions / $totalQuestions) * 100, 2) : 0,
            'questions_by_type' => $questionsByType,
            'questions_by_topic' => $questionsByTopic,
            'questions_by_creator' => $questionsByCreator,
        ];
    }

    public function approve(Question $question): Question
    {
        $question->update(['approved' => true]);
        return $question;
    }

    public function reject(Question $question): Question
    {
        $question->update(['approved' => false]);
        return $question;
    }

    public function getRandom(array $filters = [], int $count = 10): \Illuminate\Database\Eloquent\Collection
    {
        $query = Question::with(['topic', 'options', 'createdBy']);

        if (isset($filters['topic_id'])) {
            $query->where('topic_id', $filters['topic_id']);
        }

        if (isset($filters['question_type'])) {
            $query->where('question_type', $filters['question_type']);
        }

        if (isset($filters['approved_only']) && $filters['approved_only']) {
            $query->where('approved', true);
        }

        return $query->inRandomOrder()->limit($count)->get();
    }

    public function getForExamPrep(int $topicId, int $count = 20, ?string $difficulty = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = Question::where('topic_id', $topicId)
            ->where('approved', true)
            ->with(['topic', 'options', 'createdBy']);

        return $query->inRandomOrder()->limit($count)->get();
    }

    public function bulkApprove(array $questionIds): int
    {
        return Question::whereIn('id', $questionIds)
            ->update(['approved' => true]);
    }

    public function bulkReject(array $questionIds): int
    {
        return Question::whereIn('id', $questionIds)
            ->update(['approved' => false]);
    }

    public function storeMultiple(array $questionsData, int $userId = null): array
    {
        return DB::transaction(function () use ($questionsData, $userId) {
            $createdQuestions = [];

            foreach ($questionsData as $index => $questionInput) {
                $question = Question::create([
                    'question_text' => $questionInput['question_text'],
                    'instruction' => $questionInput['instruction'] ?? null,
                    'question_image' => $questionInput['question_image'] ?? null,
                    'question_type' => $questionInput['question_type'],
                    'topic_id' => $questionInput['topic_id'],
                    'exam_id' => $questionInput['exam_id'] ?? null,
                    'passage_id' => $questionInput['passage_id'] ?? null,
                    'points' => $questionInput['points'] ?? 1,
                    'explanation' => $questionInput['explanation'] ?? null,
                    'approved' => $questionInput['approved'] ?? true,
                    'order_number' => $questionInput['exam_id'] ? $index + 1 : 0,
                    'created_by' => $userId ?? $questionInput['created_by'] ?? null,
                ]);

                if ($question->created_by) {
                    $this->incrementMilestone($question->created_by, 'questions');
                }

                if (isset($questionInput['options']) && is_array($questionInput['options'])) {
                    foreach ($questionInput['options'] as $option) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $option['option_text'],
                            'is_correct' => $option['is_correct'],
                        ]);
                    }
                }

                $createdQuestions[] = $question->load(['topic', 'options', 'createdBy']);
            }

            return $createdQuestions;
        });
    }

    public function submitAnswer(Question $question, string $selectedAnswer): array
    {
        return $this->aiAutoFillService->getOrGenerateExplanation($question, $selectedAnswer);
    }

    public function improve(int $questionId): array
    {
        return $this->questionImprovementService->improveQuestion($questionId);
    }

    public function getWithRelated(int $id): array
    {
        $question = Question::with(['topic', 'options', 'createdBy', 'exam.category'])->findOrFail($id);

        $relatedIds = $question->related_questions ?? [];
        $relatedQuestions = [];

        if (!empty($relatedIds)) {
            $relatedQuestions = Question::whereIn('id', $relatedIds)
                ->with(['topic', 'options'])
                ->get();
        }

        return [
            'id' => $question->id,
            'question_text' => $question->question_text,
            'instruction' => $question->instruction,
            'question_image' => $question->question_image,
            'question_type' => $question->question_type,
            'points' => $question->points,
            'topic' => $question->topic ? [
                'id' => $question->topic->id,
                'name' => $question->topic->topic_name,
            ] : null,
            'options' => $question->options,
            'related_questions' => $relatedQuestions,
            'created_at' => $question->created_at,
            'updated_at' => $question->updated_at,
        ];
    }

    public function getQuestionsByTopicAnalytics(int $limit = 5, bool $includeInactive = false): array
    {
        $topicsQuery = Topic::withCount(['questions' => function ($query) use ($includeInactive) {
            if (!$includeInactive) {
                $query->where('approved', true);
            }
        }])
        ->with(['questions' => function ($query) use ($includeInactive) {
            if (!$includeInactive) {
                $query->where('approved', true);
            }
            $query->with(['options', 'createdBy'])
                  ->latest();
        }]);

        if (!$includeInactive) {
            $topicsQuery->where('is_active', true);
        }

        $topics = $topicsQuery->get()->map(function ($topic) {
            $questionCount = $topic->questions_count;
            $popularityScore = $questionCount * 10;

            $examUsageCount = Question::where('topic_id', $topic->id)
                ->whereHas('exams')
                ->with('exams')
                ->get()
                ->pluck('exams')
                ->flatten()
                ->unique('id')
                ->count();

            if (is_array($topic->tags)) {
                $popularityScore += count($topic->tags) * 2;
            }
            if (is_array($topic->learning_objectives)) {
                $popularityScore += count($topic->learning_objectives) * 3;
            }

            $recentQuestions = $topic->questions->where('created_at', '>', now()->subDays(30))->count();
            $popularityScore += $recentQuestions * 15;

            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'question_count' => $questionCount,
                'popularity_score' => $popularityScore,
                'category' => null,
                'tags' => $topic->tags,
                'learning_objectives_count' => is_array($topic->learning_objectives) ? count($topic->learning_objectives) : 0,
                'recent_activity' => $recentQuestions,
                'exam_usage_count' => $examUsageCount,
                'created_at' => $topic->created_at,
                'updated_at' => $topic->updated_at,
            ];
        });

        $sortedTopics = $topics->sortByDesc('popularity_score')->take($limit)->values();

        return [
            'popular_topics' => $sortedTopics,
            'total_topics_analyzed' => $topics->count(),
        ];
    }

    public function getTopicQuestions(int $topicId, array $filters = []): array
    {
        $page = $filters['page'] ?? 1;
        $perPage = $filters['per_page'] ?? 20;
        $includeUnapproved = $filters['include_unapproved'] ?? false;
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortOrder = $filters['sort_order'] ?? 'desc';

        $topic = Topic::find($topicId);
        if (!$topic) {
            throw new \Exception('Topic not found');
        }

        $questionsQuery = $topic->questions()->with(['options', 'createdBy', 'topic']);

        if (!$includeUnapproved) {
            $questionsQuery->where('approved', true);
        }

        switch ($sortBy) {
            case 'points':
                $questionsQuery->orderBy('points', $sortOrder);
                break;
            case 'question_text':
                $questionsQuery->orderBy('question_text', $sortOrder);
                break;
            case 'updated_at':
                $questionsQuery->orderBy('updated_at', $sortOrder);
                break;
            default:
                $questionsQuery->orderBy('created_at', $sortOrder);
                break;
        }

        $questions = $questionsQuery->paginate($perPage, ['*'], 'page', $page);

        return [
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'category' => null,
                'is_active' => $topic->is_active,
                'tags' => $topic->tags,
                'learning_objectives' => $topic->learning_objectives,
            ],
            'questions' => $questions,
        ];
    }

    public function createExamFromTopic(int $topicId, array $data, int $userId): array
    {
        $topic = Topic::find($topicId);
        if (!$topic) {
            throw new \Exception('Topic not found');
        }

        $questionsQuery = $topic->questions()->where('approved', true);
        $allQuestions = $questionsQuery->get();

        if ($allQuestions->isEmpty()) {
            throw new \Exception('No approved questions found for this topic');
        }

        $useAllQuestions = $data['use_all_questions'] ?? true;
        $questionCount = $data['question_count'] ?? null;

        if ($useAllQuestions) {
            $selectedQuestions = $allQuestions;
        } elseif ($questionCount && $questionCount <= $allQuestions->count()) {
            $selectedQuestions = ($data['randomize_questions'] ?? false)
                ? $allQuestions->random($questionCount)
                : $allQuestions->take($questionCount);
        } else {
            $selectedQuestions = $allQuestions;
        }

        $exam = Exam::create([
            'exam_title' => $data['exam_title'],
            'category_id' => $data['category_id'],
            'created_by' => $userId,
            'is_active' => $data['is_active'] ?? true,
        ]);

        foreach ($selectedQuestions as $index => $question) {
            $exam->questions()->attach($question->id, [
                'order_number' => $index + 1,
                'points' => $question->points ?? 1,
            ]);
        }

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category_id' => $exam->category_id,
                'is_active' => $exam->is_active,
                'created_at' => $exam->created_at,
            ],
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'questions_used' => $selectedQuestions->count(),
            'total_questions_available' => $allQuestions->count(),
            'exam_questions' => $selectedQuestions->map(function ($question) {
                return [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'points' => $question->points,
                ];
            }),
        ];
    }

    private function decodeBase64Image(string $base64String, ?string $oldPath = null): string
    {
        try {
            $image_parts = explode(';base64,', $base64String);
            $image_type_aux = explode('image/', $image_parts[0]);
            $image_type = $image_type_aux[1];
            $image_base64 = base64_decode($image_parts[1]);
            $fileName = 'questions/' . uniqid() . '.' . $image_type;
            Storage::disk('public')->put($fileName, $image_base64);

            if ($oldPath && !filter_var($oldPath, FILTER_VALIDATE_URL)) {
                Storage::disk('public')->delete($oldPath);
            }

            return $fileName;
        } catch (\Exception $e) {
            Log::error('Failed to decode base64 image: ' . $e->getMessage());
            return $base64String;
        }
    }

    private function incrementMilestone(?int $encoderId, string $targetType): void
    {
        try {
            Milestone::where('encoder_id', $encoderId)
                ->where('target_type', $targetType)
                ->where('status', 'active')
                ->whereDate('period_start', '<=', now())
                ->whereDate('period_end', '>=', now())
                ->increment('current_count');
        } catch (\Exception $e) {
            Log::warning('Milestone increment failed: ' . $e->getMessage());
        }
    }
}
