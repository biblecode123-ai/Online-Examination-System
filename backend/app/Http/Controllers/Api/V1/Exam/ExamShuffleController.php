<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\ExamShuffleSettingsResource;
use App\Http\Resources\QuestionShuffleRuleResource;
use App\Models\Exam;
use App\Models\ExamShuffleSettings;
use App\Models\QuestionShuffleRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ExamShuffleController extends BaseController
{
    /**
     * Get shuffle settings for an exam.
     *
     * @param  int  $examId
     * @return ExamShuffleSettingsResource|\Illuminate\Http\JsonResponse
     */
    public function getSettings($examId): ExamShuffleSettingsResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $settings = $exam->shuffleSettings ?? new ExamShuffleSettings([
            'exam_id' => $examId,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'shuffle_type' => 'none',
            'shuffle_specific_questions' => [],
            'enabled' => false,
            'created_by' => request()->user()->id,
        ]);

        return new ExamShuffleSettingsResource($settings);
    }

    /**
     * Create or update shuffle settings for an exam.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $examId
     * @return ExamShuffleSettingsResource|\Illuminate\Http\JsonResponse
     */
    public function saveSettings(Request $request, $examId): ExamShuffleSettingsResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'shuffle_type' => 'required|in:all,specific,none',
            'shuffle_specific_questions' => 'array',
            'shuffle_specific_questions.*' => 'integer|exists:questions,id',
            'enabled' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Validate that specific questions belong to this exam
        if ($request->shuffle_type === 'specific' && !empty($request->shuffle_specific_questions)) {
            $examQuestionIds = $exam->questions->pluck('id')->toArray();
            $invalidQuestions = array_diff($request->shuffle_specific_questions, $examQuestionIds);
            
            if (!empty($invalidQuestions)) {
                return response()->json([
                    'errors' => [
                        'shuffle_specific_questions' => 'Invalid question IDs: ' . implode(', ', $invalidQuestions)
                    ]
                ], 422);
            }
        }

        $settings = ExamShuffleSettings::updateOrCreate(
            ['exam_id' => $examId],
            array_merge($request->all(), [
                'created_by' => $request->user()->id,
            ])
        );

        return new ExamShuffleSettingsResource($settings);
    }

    /**
     * Delete shuffle settings for an exam.
     *
     * @param  int  $examId
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteSettings($examId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $settings = $exam->shuffleSettings;
        
        if ($settings) {
            $settings->delete();
        }

        return response()->json(['message' => 'Shuffle settings deleted successfully']);
    }

    /**
     * Get question shuffle rules for an exam.
     *
     * @param  int  $examId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function getQuestionRules($examId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $rules = QuestionShuffleRule::where('exam_id', $examId)
            ->with(['question', 'creator'])
            ->get();

        return QuestionShuffleRuleResource::collection($rules);
    }

    /**
     * Create or update a question shuffle rule.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $examId
     * @param  int  $questionId
     * @return QuestionShuffleRuleResource|\Illuminate\Http\JsonResponse
     */
    public function saveQuestionRule(Request $request, $examId, $questionId): QuestionShuffleRuleResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'shuffle_options' => 'boolean',
            'option_groups' => 'array',
            'option_groups.*' => 'array',
            'option_groups.*.*' => 'integer|exists:question_options,id',
            'keep_correct_position' => 'boolean',
            'shuffle_notes' => 'nullable|string|max:500',
            'choice_positions' => 'array',
            'choice_positions.*' => 'integer|min:0',
            'position_constraints' => 'array',
            'shuffle_strategy' => 'in:random,weighted,pattern,fixed',
            'shuffle_weights' => 'array',
            'shuffle_weights.*' => 'integer|min:1',
            'position_patterns' => 'array',
            'preserve_relative_order' => 'boolean',
            'fixed_positions' => 'array',
            'fixed_positions.*' => 'integer|min:0',
            'enable_adaptive_shuffling' => 'boolean',
            'adaptive_rules' => 'array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Validate that question belongs to this exam
        if (!$exam->questions()->where('id', $questionId)->exists()) {
            return response()->json(['errors' => ['question_id' => 'Question does not belong to this exam']], 422);
        }

        // Validate option groups if provided
        if (!empty($request->option_groups)) {
            $questionOptionIds = \App\Models\QuestionOption::where('question_id', $questionId)->pluck('id')->toArray();
            
            foreach ($request->option_groups as $groupName => $optionIds) {
                $invalidOptions = array_diff($optionIds, $questionOptionIds);
                if (!empty($invalidOptions)) {
                    return response()->json([
                        'errors' => [
                            'option_groups' => "Invalid option IDs in group '{$groupName}': " . implode(', ', $invalidOptions)
                        ]
                    ], 422);
                }
            }
        }

        $rule = QuestionShuffleRule::updateOrCreate(
            ['exam_id' => $examId, 'question_id' => $questionId],
            array_merge($request->all(), [
                'created_by' => $request->user()->id,
            ])
        );

        $rule->load(['question', 'creator']);

        return new QuestionShuffleRuleResource($rule);
    }

    /**
     * Delete a question shuffle rule.
     *
     * @param  int  $examId
     * @param  int  $questionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function deleteQuestionRule($examId, $questionId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $rule = QuestionShuffleRule::where('exam_id', $examId)
            ->where('question_id', $questionId)
            ->first();

        if ($rule) {
            $rule->delete();
        }

        return response()->json(['message' => 'Question shuffle rule deleted successfully']);
    }

    /**
     * Bulk update shuffle settings for multiple questions.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $examId
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateQuestionRules(Request $request, $examId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'rules' => 'required|array',
            'rules.*.question_id' => 'required|integer|exists:questions,id',
            'rules.*.shuffle_options' => 'boolean',
            'rules.*.option_groups' => 'array',
            'rules.*.keep_correct_position' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $updatedRules = [];
        $errors = [];

        foreach ($request->rules as $ruleData) {
            $questionId = $ruleData['question_id'];
            
            // Validate that question belongs to this exam
            if (!$exam->questions()->where('id', $questionId)->exists()) {
                $errors[] = "Question ID {$questionId} does not belong to this exam";
                continue;
            }

            try {
                $rule = QuestionShuffleRule::updateOrCreate(
                    ['exam_id' => $examId, 'question_id' => $questionId],
                    array_merge($ruleData, [
                        'created_by' => $request->user()->id,
                    ])
                );
                
                $updatedRules[] = new QuestionShuffleRuleResource($rule);
            } catch (\Exception $e) {
                $errors[] = "Failed to update rule for question ID {$questionId}: " . $e->getMessage();
            }
        }

        return response()->json([
            'message' => 'Bulk update completed',
            'updated_rules' => $updatedRules,
            'errors' => $errors,
        ]);
    }

    /**
     * Preview shuffled questions for a student.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $examId
     * @return \Illuminate\Http\JsonResponse
     */
    public function previewShuffledExam(Request $request, $examId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $studentId = $request->student_id;
        
        // Get exam questions with options
        $questions = $exam->questions()
            ->with(['options'])
            ->get()
            ->map(function ($question) {
                return [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'options' => $question->options->map(function ($option) {
                        return [
                            'id' => $option->id,
                            'option_text' => $option->option_text,
                            'is_correct' => $option->is_correct,
                        ];
                    })->toArray(),
                ];
            })
            ->toArray();

        // Apply shuffle settings
        $settings = $exam->shuffleSettings;
        if ($settings && $settings->isActive()) {
            $shuffledQuestions = $settings->applyToQuestions($questions, $studentId);
        } else {
            $shuffledQuestions = $questions;
        }

        return response()->json([
            'exam_id' => $examId,
            'student_id' => $studentId,
            'shuffle_enabled' => $settings ? $settings->isActive() : false,
            'shuffle_summary' => $settings ? $settings->summary : 'No shuffling enabled',
            'questions' => $shuffledQuestions,
        ]);
    }

    /**
     * Get shuffle statistics for an exam.
     *
     * @param  int  $examId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStatistics($examId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $settings = $exam->shuffleSettings;
        $questionRules = QuestionShuffleRule::where('exam_id', $examId)->get();

        $statistics = [
            'exam_id' => $examId,
            'exam_title' => $exam->exam_title,
            'total_questions' => $exam->questions->count(),
            'shuffle_enabled' => $settings ? $settings->enabled : false,
            'shuffle_active' => $settings ? $settings->isActive() : false,
            'shuffle_type' => $settings ? $settings->shuffle_type : 'none',
            'shuffle_questions' => $settings ? $settings->shuffle_questions : false,
            'shuffle_options' => $settings ? $settings->shuffle_options : false,
            'specific_questions_count' => $settings ? count($settings->shuffle_specific_questions ?? []) : 0,
            'question_rules_count' => $questionRules->count(),
            'question_rules_with_option_groups' => $questionRules->whereNotNull('option_groups')->count(),
            'question_rules_keep_correct_position' => $questionRules->where('keep_correct_position', true)->count(),
            'mcq_questions_count' => $exam->questions()->where('question_type', 'multiple_choice')->count(),
            'advanced_mcq_rules_count' => $questionRules->filter(function($rule) {
                return $rule->isMultipleChoice() && $rule->hasAdvancedConfiguration();
            })->count(),
            'created_by' => $settings ? $settings->created_by : null,
            'created_at' => $settings ? $settings->created_at : null,
            'updated_at' => $settings ? $settings->updated_at : null,
        ];

        return response()->json($statistics);
    }

    /**
     * Get available shuffle strategies for MCQ questions.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAvailableStrategies(): \Illuminate\Http\JsonResponse
    {
        $service = new \App\Services\AdvancedMCQShuffleService();
        $strategies = $service->getAvailableStrategies();

        return response()->json($strategies);
    }

    /**
     * Get suggested shuffle strategy for a question.
     *
     * @param  int  $examId
     * @param  int  $questionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSuggestedStrategy($examId, $questionId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $question = $exam->questions()->where('id', $questionId)->first();
        
        if (!$question) {
            return response()->json(['message' => 'Question not found in this exam'], 404);
        }

        if ($question->question_type !== 'multiple_choice') {
            return response()->json([
                'message' => 'Advanced strategies only available for multiple choice questions',
                'suggested_strategy' => 'random'
            ]);
        }

        $rule = QuestionShuffleRule::where('exam_id', $examId)
            ->where('question_id', $questionId)
            ->first();

        if (!$rule) {
            return response()->json([
                'suggested_strategy' => 'random',
                'reason' => 'No existing rule found, using default'
            ]);
        }

        $suggestedStrategy = $rule->getSuggestedStrategy();

        return response()->json([
            'question_id' => $questionId,
            'question_type' => $question->question_type,
            'options_count' => $question->options->count(),
            'suggested_strategy' => $suggestedStrategy,
            'current_strategy' => $rule->shuffle_strategy ?? 'random',
            'reason' => $this->getStrategyReason($rule, $suggestedStrategy)
        ]);
    }

    /**
     * Generate advanced shuffle preview for a specific question.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $examId
     * @param  int  $questionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function generateAdvancedPreview(Request $request, $examId, $questionId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $question = $exam->questions()->where('id', $questionId)->first();
        
        if (!$question) {
            return response()->json(['message' => 'Question not found in this exam'], 404);
        }

        if ($question->question_type !== 'multiple_choice') {
            return response()->json([
                'message' => 'Advanced preview only available for multiple choice questions',
                'question_type' => $question->question_type
            ]);
        }

        $rule = QuestionShuffleRule::where('exam_id', $examId)
            ->where('question_id', $questionId)
            ->first();

        if (!$rule) {
            return response()->json([
                'message' => 'No shuffle rule found for this question',
                'suggestion' => 'Create a shuffle rule first to generate preview'
            ]);
        }

        $preview = $rule->generateShufflePreview($request->student_id);

        return response()->json([
            'exam_id' => $examId,
            'question_id' => $questionId,
            'question_text' => substr($question->question_text, 0, 100) . '...',
            'student_id' => $request->student_id,
            'shuffle_strategy' => $rule->shuffle_strategy ?? 'random',
            'configuration_summary' => $rule->getConfigurationSummary(),
            'preview' => $preview
        ]);
    }

    /**
     * Validate advanced MCQ shuffle configuration.
     *
     * @param  int  $examId
     * @param  int  $questionId
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateAdvancedConfig($examId, $questionId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($examId);
        
        // Check if user can manage this exam
        if (!$this->canManageExam($exam)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $question = $exam->questions()->where('id', $questionId)->first();
        
        if (!$question) {
            return response()->json(['message' => 'Question not found in this exam'], 404);
        }

        $rule = QuestionShuffleRule::where('exam_id', $examId)
            ->where('question_id', $questionId)
            ->first();

        if (!$rule) {
            return response()->json([
                'valid' => true,
                'message' => 'No shuffle rule to validate'
            ]);
        }

        $errors = $rule->validateAdvancedConfig();

        return response()->json([
            'valid' => empty($errors),
            'errors' => $errors,
            'question_type' => $question->question_type,
            'has_advanced_config' => $rule->hasAdvancedConfiguration()
        ]);
    }

    /**
     * Get reason for suggested strategy.
     */
    private function getStrategyReason(QuestionShuffleRule $rule, string $strategy): string
    {
        $optionCount = $rule->question->options->count();
        
        switch ($strategy) {
            case 'weighted':
                return "Question has {$optionCount} options, weighted shuffling provides better distribution";
            case 'pattern':
                return 'Position constraints detected, pattern shuffling handles constraints better';
            case 'fixed':
                return 'Fixed positions configured, using fixed position strategy';
            default:
                return 'Using default random strategy for optimal performance';
        }
    }

    /**
     * Check if user can manage the exam.
     *
     * @param  \App\Models\Exam  $exam
     * @return bool
     */
    private function canManageExam(Exam $exam): bool
    {
        $user = request()->user();
        
        if (!$user) {
            return false;
        }

        // Admin can manage all exams
        if ($user->role()?->first()?->slug === 'admin') {
            return true;
        }

        // Encoder can manage all exams
        if ($user->role()?->first()?->slug === 'encoder') {
            return true;
        }

        // Teacher can manage their own exams
        if ($user->role()?->first()?->slug === 'teacher' && $exam->created_by === $user->id) {
            return true;
        }

        return false;
    }
}
