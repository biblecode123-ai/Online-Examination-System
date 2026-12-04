<?php

namespace App\Services\AIImport;

use App\Models\Question;
use App\Models\QuestionVisualization;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class VisualizationService
{
    private AIProviderManager $aiManager;
    private ?int $userId = null;

    public function __construct()
    {
        $this->aiManager = (new AIProviderManager())
            ->setFeature('visualization');
    }

    /**
     * Set the authenticated user ID for request logging.
     */
    public function setUserContext(?int $userId): self
    {
        $this->userId = $userId;
        $this->aiManager->setUserId($userId);
        return $this;
    }

    public function generateForQuestion(Question $question, bool $force = false): array
    {
        // Fail fast if no AI provider API key is configured
        if (!$this->aiManager->isConfigured()) {
            Log::error('VisualizationService: AI provider is not configured. Set the API key in System Settings.');
            throw new \RuntimeException('AI service is not configured. Please set the API key in System Settings.');
        }

        $existing = $question->questionVisualization;

        if ($existing && $existing->isCompleted() && !$force) {
            return $existing->toArray();
        }

        if ($existing && $existing->isProcessing()) {
            return ['status' => 'processing', 'message' => 'Visualization is already being generated'];
        }

        $visualization = $existing ?? new QuestionVisualization([
            'question_id' => $question->id,
            'status' => 'pending',
            'generation_version' => $existing ? $existing->generation_version + 1 : 1,
        ]);

        // Persist new records first so subsequent update() and fresh() work correctly
        if (!$visualization->exists) {
            $visualization->save();
        }

        $visualization->update(['status' => 'processing']);

        $startTime = microtime(true);

        try {
            $systemPrompt = $this->loadSystemPrompt();
            $userPrompt = $this->buildUserPrompt($question);

            $result = $this->aiManager->generateResponse($systemPrompt, $userPrompt);
            $elapsed = microtime(true) - $startTime;

            $parsed = $this->parseVisualizationResponse($result);

            $visualization->update([
                'concept' => $parsed['concept'],
                'learning_objective' => $parsed['learning_objective'],
                'visualization_type' => $parsed['visualization_type'],
                'visualization_json' => $parsed['visualization_data'],
                'image_prompt' => $parsed['image_prompt'],
                'status' => 'completed',
                'ai_provider' => $this->aiManager->getProviderName(),
                'ai_model' => $this->aiManager->getModelName(),
                'confidence' => $parsed['confidence'],
                'student_focus' => $parsed['student_focus'],
                'keywords' => $parsed['keywords'],
                'generation_time_ms' => (int) round($elapsed * 1000),
                'error_message' => null,
            ]);

            $question->update([
                'visualization_type' => $parsed['visualization_type'],
                'visualization_data' => $parsed['visualization_data'],
                'visualization_image_prompt' => $parsed['image_prompt'],
                'visualization_generated' => true,
            ]);

            Log::info("Visualization generated for question {$question->id}", [
                'type' => $parsed['visualization_type'],
                'time_ms' => (int) round($elapsed * 1000),
                'provider' => $this->aiManager->getProviderName(),
                'model' => $this->aiManager->getModelName(),
                'version' => $visualization->generation_version,
            ]);

            return $visualization->fresh()->toArray();
        } catch (\Throwable $e) {
            $elapsed = microtime(true) - $startTime;

            $visualization->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'generation_time_ms' => (int) round($elapsed * 1000),
            ]);

            Log::error("Visualization generation failed for question {$question->id}: " . $e->getMessage(), [
                'time_ms' => (int) round($elapsed * 1000),
                'provider' => $this->aiManager->getProviderName(),
                'model' => $this->aiManager->getModelName(),
            ]);

            throw $e;
        }
    }

    public function generateForQuestions(array $questions, bool $force = false): array
    {
        $results = [];
        foreach ($questions as $question) {
            try {
                $results[$question->id] = $this->generateForQuestion($question, $force);
            } catch (\Throwable $e) {
                Log::error("Failed to generate visualization for question {$question->id}: " . $e->getMessage());
                $results[$question->id] = ['error' => $e->getMessage()];
            }
        }
        return $results;
    }

    public function getByQuestion(Question $question): ?array
    {
        $visualization = $question->questionVisualization;
        return $visualization ? $visualization->toArray() : null;
    }

    public function deleteForQuestion(Question $question): bool
    {
        $visualization = $question->questionVisualization;

        if (!$visualization) {
            return false;
        }

        $visualization->delete();

        $question->update([
            'visualization_type' => null,
            'visualization_data' => null,
            'visualization_image_prompt' => null,
            'visualization_generated' => false,
        ]);

        return true;
    }

    public function generateForExam(int $examId, bool $async = true): array
    {
        $questions = Question::whereHas('exams', fn($q) => $q->where('exam_id', $examId))
            ->with(['options', 'topic', 'chapter', 'course'])
            ->get();

        return $this->processBatch($questions, $async);
    }

    public function generateForChapter(int $chapterId, bool $async = true): array
    {
        $questions = Question::where('chapter_id', $chapterId)
            ->with(['options', 'topic', 'chapter', 'course'])
            ->get();

        return $this->processBatch($questions, $async);
    }

    public function generateForSubject(int $courseId, bool $async = true): array
    {
        $questions = Question::where('course_id', $courseId)
            ->with(['options', 'topic', 'chapter', 'course'])
            ->get();

        return $this->processBatch($questions, $async);
    }

    private function processBatch($questions, bool $async): array
    {
        if ($async) {
            foreach ($questions as $question) {
                \App\Jobs\GenerateVisualizationJob::dispatch($question->id);
            }
            return [
                'status' => 'queued',
                'count' => $questions->count(),
                'message' => "Visualization generation queued for {$questions->count()} questions",
            ];
        }

        return $this->generateForQuestions($questions->all());
    }

    private function loadSystemPrompt(): string
    {
        $path = resource_path('prompts/question_visualization.txt');

        if (File::exists($path)) {
            return File::get($path);
        }

        return $this->getDefaultSystemPrompt();
    }

    private function buildUserPrompt(Question $question): string
    {
        $questionText = $question->question_text ?? '';
        $answer = $question->answer ?? '';
        $explanation = $question->explanation ?? '';
        $options = $question->options()->get()
            ->map(fn($o) => "{$o->option_label}) {$o->option_text}" . ($o->is_correct ? ' [CORRECT]' : ''))
            ->implode("\n");

        $subject = $question->course ? $question->course->course_name : '';
        $chapter = $question->chapter ? $question->chapter->chapter_name : '';
        $topic = $question->topic ? $question->topic->topic_name : '';
        $grade = $question->course && method_exists($question->course, 'grade_level') ? $question->course->grade_level : '';

        $prompt = "Subject\n{$subject}\n\n";
        $prompt .= "Grade\n{$grade}\n\n";
        $prompt .= "Course\n{$subject}\n\n";
        $prompt .= "Chapter\n{$chapter}\n\n";
        $prompt .= "Topic\n{$topic}\n\n";
        $prompt .= "Question\n{$questionText}\n\n";
        $prompt .= "Correct Answer\n{$answer}\n\n";

        if ($explanation) {
            $prompt .= "Explanation\n{$explanation}\n\n";
        }

        $prompt .= "Bloom Level\n{$question->bloom_level}\n\n";
        $prompt .= "Knowledge Domain\n{$question->domain}\n\n";

        if ($options) {
            $prompt .= "Options\n{$options}\n\n";
        }

        return $prompt;
    }

    private function parseVisualizationResponse(array $result): array
    {
        return [
            'concept' => $result['concept'] ?? '',
            'learning_objective' => $result['learning_objective'] ?? '',
            'visualization_type' => $result['visualization_type'] ?? 'text_only',
            'requires_image' => $result['requires_image'] ?? false,
            'image_prompt' => $result['image_prompt'] ?? null,
            'visualization_data' => $result['visualization_data'] ?? (object) [],
            'student_focus' => $result['student_focus'] ?? [],
            'keywords' => array_merge($result['labels'] ?? [], $result['student_focus'] ?? []),
            'difficulty' => $result['difficulty'] ?? 'Medium',
            'confidence' => $result['confidence'] ?? 0.95,
        ];
    }

    private function getDefaultSystemPrompt(): string
    {
        return <<<'PROMPT'
You are an expert educational content designer, curriculum specialist, teacher, and scientific visualization architect.

Your task is to transform exam questions into powerful educational visual learning experiences.

You are working for Ofijan, an educational exam preparation platform.

Your responsibility is NOT to answer questions.

Your responsibility is NOT to rewrite explanations.

Your responsibility is to understand the educational concept behind the question and design the best visualization that helps students understand that concept.

RULES:
- Return ONLY valid JSON, no markdown, no explanation.
- Do NOT include your internal reasoning in the response.
- Only return the final JSON structure.

Visualization Types - Choose ONE:
scientific_diagram, anatomy_diagram, biology_process, cell_structure, chemical_structure, chemical_reaction, physics_diagram, physics_simulation, electric_circuit, mathematical_steps, geometry, graph, chart, timeline, historical_map, geographical_map, flowchart, process_diagram, cycle_diagram, concept_map, mind_map, comparison_table, hierarchy, algorithm_flow, network_diagram, ecosystem, food_chain, food_web, solar_system, 3d_model, interactive_scene, educational_image, text_only

JSON FORMAT:
{
  "concept": "string - the core concept being tested",
  "learning_objective": "string - what the student should understand",
  "visualization_type": "string - one of the visualization types listed above",
  "requires_image": false,
  "image_prompt": "string or null - detailed image prompt if requires_image is true",
  "visualization_data": {} - structured data for the visualization,
  "student_focus": ["string"] - key elements students should focus on,
  "labels": ["string"] - labels for the visualization,
  "interaction": "string - interaction description",
  "difficulty": "easy|medium|hard",
  "confidence": 0.95
}
PROMPT;
    }
}
