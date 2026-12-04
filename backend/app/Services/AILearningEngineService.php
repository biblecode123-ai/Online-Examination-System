<?php

namespace App\Services;

use App\Models\StudyMaterial;
use App\Models\StudyMaterialAnalysis;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AILearningEngineService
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
     * Analyze a study material and store results.
     */
    public function analyzeMaterial(StudyMaterial $material, int $userId): ?StudyMaterialAnalysis
    {
        $content = $this->extractContent($material);

        if (empty($content)) {
            Log::warning("No content available for analysis of material ID: {$material->id}");
            return null;
        }

        $summary = $this->generateSummary($content);
        $concepts = $this->extractConcepts($content);
        $objectives = $this->generateLearningObjectives($content);
        $flashcards = $this->generateFlashcards($content);
        $keyTerms = $this->extractKeyTerms($content);

        return StudyMaterialAnalysis::create([
            'study_material_id' => $material->id,
            'user_id' => $userId,
            'summary' => $summary,
            'concepts' => $concepts,
            'learning_objectives' => $objectives,
            'flashcards' => $flashcards,
            'key_terms' => $keyTerms,
            'metadata' => [
                'content_length' => strlen($content),
                'analyzed_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Generate a summary of the content.
     */
    public function generateSummary(string $content): ?string
    {
        $prompt = "You are an educational AI assistant. Provide a clear, concise summary of the following study material. "
            . "The summary should be 3-5 paragraphs covering the main ideas, key concepts, and important takeaways.\n\n"
            . "Study Material:\n" . substr($content, 0, 8000);

        return $this->callApi($prompt, 1024);
    }

    /**
     * Extract key concepts from the content.
     */
    public function extractConcepts(string $content): ?array
    {
        $prompt = "Analyze the following study material and extract the key concepts. Return ONLY a JSON array of objects "
            . "with 'name' (string), 'description' (string, 1-2 sentences), and 'importance' (high/medium/low).\n\n"
            . "Study Material:\n" . substr($content, 0, 8000) . "\n\nReturn ONLY valid JSON, no other text.";

        $response = $this->callApi($prompt, 2048);
        return $this->parseJsonResponse($response);
    }

    /**
     * Generate learning objectives from the content.
     */
    public function generateLearningObjectives(string $content): ?array
    {
        $prompt = "Based on the following study material, generate specific learning objectives using Bloom's Taxonomy. "
            . "Return ONLY a JSON array of objects with 'objective' (string), 'bloom_level' (remember/understand/apply/analyze/evaluate/create), "
            . "and 'assessment_suggestion' (how to test this objective).\n\n"
            . "Study Material:\n" . substr($content, 0, 8000) . "\n\nReturn ONLY valid JSON, no other text.";

        $response = $this->callApi($prompt, 2048);
        return $this->parseJsonResponse($response);
    }

    /**
     * Generate flashcards from the content.
     */
    public function generateFlashcards(string $content): ?array
    {
        $prompt = "Create flashcards from the following study material. Return ONLY a JSON array of objects "
            . "with 'front' (question or term) and 'back' (answer or definition).\n"
            . "Create 8-15 flashcards covering the most important concepts.\n\n"
            . "Study Material:\n" . substr($content, 0, 8000) . "\n\nReturn ONLY valid JSON, no other text.";

        $response = $this->callApi($prompt, 2048);
        return $this->parseJsonResponse($response);
    }

    /**
     * Extract key terms and definitions.
     */
    public function extractKeyTerms(string $content): ?array
    {
        $prompt = "Extract key terms and their definitions from the following study material. "
            . "Return ONLY a JSON array of objects with 'term' (string) and 'definition' (string).\n\n"
            . "Study Material:\n" . substr($content, 0, 8000) . "\n\nReturn ONLY valid JSON, no other text.";

        $response = $this->callApi($prompt, 2048);
        return $this->parseJsonResponse($response);
    }

    /**
     * Extract readable content from a material.
     */
    protected function extractContent(StudyMaterial $material): string
    {
        $content = $material->cleaned_content
            ?? $material->extracted_content
            ?? $material->content
            ?? '';

        return trim($content);
    }

    /**
     * Call the OpenAI API.
     */
    protected function callApi(string $prompt, int $maxTokens = 2048): ?string
    {
        if (empty($this->apiKey)) {
            Log::error('OpenAI API key is missing in AILearningEngineService.');
            return null;
        }

        try {
            $response = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl, [
                    'model' => $this->model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are an expert educational AI assistant that helps students learn effectively. Always return valid JSON when JSON is requested.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => $maxTokens,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['choices'][0]['message']['content'] ?? null;
            }

            Log::error('AILearningEngineService API error: ' . $response->body());
            return null;
        } catch (\Exception $e) {
            Log::error('AILearningEngineService Exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Parse a JSON response string into an array.
     */
    protected function parseJsonResponse(?string $response): ?array
    {
        if (!$response) return null;

        $response = trim($response);
        // Strip markdown code fences if present
        if (str_starts_with($response, '```')) {
            $response = preg_replace('/^```(?:json)?\s*/i', '', $response);
            $response = preg_replace('/\s*```$/i', '', $response);
        }

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }
}
