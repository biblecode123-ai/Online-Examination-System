<?php

namespace App\Services;

use App\Models\StudyMaterial;
use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\StudyPlanTarget;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DocumentPlanService
{
    protected string $apiKey;
    protected string $model;
    protected string $baseUrl = 'https://api.openai.com/v1/chat/completions';

    public function __construct()
    {
        $this->apiKey = env('OPENAI_API_KEY') ?? config('services.openai.key') ?? '';
        $this->model = env('OPENAI_MODEL', 'gpt-4.1-mini');
    }

    /**
     * Generate a study plan from a study material's content.
     */
    public function generatePlanFromMaterial(
        StudyMaterial $material,
        int $studentId,
        int $days = 7,
        ?string $title = null
    ): ?StudyPlan {
        $content = $material->cleaned_content
            ?? $material->extracted_content
            ?? $material->content
            ?? $material->description
            ?? '';

        if (empty($content)) {
            Log::warning("No content available for plan generation from material ID: {$material->id}");
            return null;
        }

        $planData = $this->generatePlanData($content, $days, $material->title);

        if (!$planData) {
            return null;
        }

        // Determine target type and IDs from material
        $targetType = 'topic';
        $targetIdField = 'topic_id';
        $targetIdValue = $material->topic_id;

        if ($material->sub_topic_id) {
            $targetType = 'sub_topic';
            $targetIdField = 'sub_topic_id';
            $targetIdValue = $material->sub_topic_id;
        } elseif ($material->chapter_id) {
            $targetType = 'chapter';
            $targetIdField = 'chapter_id';
            $targetIdValue = $material->chapter_id;
        } elseif ($material->course_id) {
            $targetType = 'course';
            $targetIdField = 'course_id';
            $targetIdValue = $material->course_id;
        }

        // Create the plan
        $plan = StudyPlan::create([
            'student_id' => $studentId,
            'purpose' => 'other',
            'status' => 'active',
        ]);

        // Create a single target linking to the material's hierarchy
        if ($targetIdValue) {
            $target = StudyPlanTarget::create([
                'study_plan_id' => $plan->id,
                'target_type' => $targetType,
                $targetIdField => $targetIdValue,
            ]);

            // Create tasks from generated topics
            if (!empty($planData['topics'])) {
                foreach ($planData['topics'] as $index => $topicData) {
                    if (!empty($topicData['tasks'])) {
                        foreach ($topicData['tasks'] as $taskIndex => $taskData) {
                            StudyPlanTask::create([
                                'study_plan_id' => $plan->id,
                                'study_plan_target_id' => $target->id,
                                'title' => $taskData['title'] ?? "Task " . ($taskIndex + 1),
                                'description' => $taskData['description'] ?? null,
                                'scheduled_date' => now()->addDays($index)->toDateString(),
                                'status' => 'pending',
                                'sort_order' => ($index * 10) + $taskIndex,
                                'planned_minutes' => $taskData['duration_minutes'] ?? 30,
                            ]);
                        }
                    }
                }
            }
        }

        return $plan->load(['targets', 'targets.tasks']);
    }

    /**
     * Call AI to generate structured plan data from content.
     */
    protected function generatePlanData(string $content, int $days, string $materialTitle): ?array
    {
        if (empty($this->apiKey)) {
            Log::error('OpenAI API key is missing in DocumentPlanService.');
            return null;
        }

        $prompt = "You are an expert study planner. Based on the following study material, create a structured {$days}-day study plan.\n\n"
            . "Material Title: {$materialTitle}\n\n"
            . "Content:\n" . substr($content, 0, 6000) . "\n\n"
            . "Return ONLY a JSON object with this structure:\n"
            . "{\n"
            . '  "description": "Brief overview of the plan",'
            . "\n"
            . '  "topics": ['
            . "\n"
            . "    {\n"
            . '      "title": "Topic name",'
            . "\n"
            . '      "description": "What this topic covers",'
            . "\n"
            . '      "tasks": ['
            . "\n"
            . "        {\n"
            . '          "title": "Specific study task",'
            . "\n"
            . '          "description": "What to do",'
            . "\n"
            . '          "duration_minutes": 30'
            . "\n"
            . "        }\n"
            . "      ]\n"
            . "    }\n"
            . "  ]\n"
            . "}\n\n"
            . "Create 3-6 topics with 2-4 tasks each. Be specific and actionable. Return ONLY valid JSON.";

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl, [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => 'You are an expert educational study planner. Return only valid JSON.'],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 2048,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;
                return $this->parseJsonResponse($text);
            }

            Log::error('DocumentPlanService API error: ' . $response->body());
            return null;
        } catch (\Exception $e) {
            Log::error('DocumentPlanService Exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse JSON response.
     */
    protected function parseJsonResponse(?string $response): ?array
    {
        if (!$response) return null;
        $response = trim($response);
        if (str_starts_with($response, '```')) {
            $response = preg_replace('/^```(?:json)?\s*/i', '', $response);
            $response = preg_replace('/\s*```$/i', '', $response);
        }
        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }
}
