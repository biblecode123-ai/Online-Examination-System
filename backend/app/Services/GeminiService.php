<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiService
{
    // Updated: 2026-04-02 07:50
    protected string $apiKey;
    protected string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent';

    public function __construct()
    {
        $this->apiKey = config('services.gemini.key') ?? env('GEMINI_API_KEY') ?? '';
    }

    /**
     * Enhance content using Gemini API.
     *
     * @param string $content
     * @param string $mode
     * @return string|null
     */
    public function enhance(string $content, string $mode = 'general'): ?string
    {
        if (empty($this->apiKey)) {
            Log::error('Gemini API key is missing.');
            return null;
        }

        $prompt = $this->getPrompt($mode, $content);

        try {
            $response = Http::timeout(30)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}?key={$this->apiKey}", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 2048,
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            }

            Log::error('Gemini API error: ' . $response->body());
            return null;

        }
        catch (\Exception $e) {
            Log::error('Gemini Service Exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get specific prompt based on mode.
     */
    public function getPrompt(string $mode, string $content): string
    {
        $base = "You are a professional blog editor. Improve the following blog post by fixing grammar, improving clarity, and making it engaging while keeping the original meaning. Do not make it too long. Output ONLY the improved blog content without any preamble or conversational text.\n\nContent to enhance:\n\n";

        $variations = [
            'seo' => "You are an SEO expert. Optimize the following blog post for search engines. Focus on keyword placement, better headings, and readability while maintaining the original meaning. Output ONLY the improved content.\n\nContent to optimize:\n\n",
            'professional' => "You are a professional business editor. Rewrite the following blog post to be more formal, authoritative, and professional. Keep the original meaning but improve the vocabulary and tone. Output ONLY the improved content.\n\nContent to professionalize:\n\n",
            'shorter' => "Summarize and condense the following blog post. Keep it concise, punchy, and engaging while preserving all key information. Output ONLY the shortened content.\n\nContent to shorten:\n\n",
        ];

        $prefix = $variations[$mode] ?? $base;
        return $prefix . $content;
    }

    /**
     * Fix grammar and spelling errors.
     */
    public function fixGrammar(string $content): ?string
    {
        $prompt = "You are a professional editor. Analyze the following text for grammar, spelling, and punctuation errors. Fix all errors and return ONLY the corrected text without any explanations or comments.\n\nText to correct:\n" . $content;

        return $this->callApi($prompt);
    }

    /**
     * Validate content ideas and ensure originality.
     */
    public function validateContent(string $title, string $content): ?string
    {
        $prompt = "You are a content strategy expert. Analyze the following blog post for originality, value, and uniqueness. Provide a detailed evaluation in JSON format with these fields:\n\n1. originality_score (0-100)\n2. value_score (0-100)\n3. engagement_potential (0-100)\n4. originality_notes (specific feedback on uniqueness)\n5. value_proposition (what makes this content valuable)\n6. improvement_suggestions (specific actionable suggestions)\n7. originality_issues (if any potential plagiarism concerns)\n\nBlog Title: {$title}\nBlog Content: {$content}\n\nReturn ONLY valid JSON, no other text.";

        return $this->callApi($prompt);
    }

    /**
     * Optimize headlines for maximum engagement.
     */
    public function optimizeHeadline(string $title, string $content): ?string
    {
        $prompt = "You are an expert copywriter specializing in attention-grabbing headlines. Analyze the following title and content, then provide 5 optimized headline options that maximize reader engagement and click-through potential.\n\nFor each headline, include:\n- The headline text\n- A brief explanation of why it works\n- An engagement score (0-100)\n\nOriginal Title: {$title}\nContent: {$content}\n\nReturn ONLY a JSON array of headline objects with fields: headline, explanation, score. No other text.";

        return $this->callApi($prompt);
    }

    /**
     * Generate an explanation for a question.
     */
    public function explainQuestion(string $question, string $answer, array $options = [], string $level = 'detailed'): ?string
    {
        $optionsText = !empty($options) ? "Options:\n" . implode("\n", array_map(fn($o) => "- " . ($o['text'] ?? $o), $options)) : "";
        
        $prompts = [
            'brief' => "Provide a brief, 1-2 sentence explanation of why '{$answer}' is the correct answer to the question: '{$question}'. {$optionsText}",
            'detailed' => "Provide a detailed explanation of why '{$answer}' is the correct answer to the question: '{$question}'. {$optionsText}\nInclude key concepts and common pitfalls. Format with markdown.",
            'comprehensive' => "Provide a comprehensive breakdown and analysis of the question: '{$question}'.\nCorrect Answer: '{$answer}'.\n{$optionsText}\nInclude:\n1. Question Breakdown\n2. Why the correct answer is right\n3. Why other options might be wrong\n4. Key Takeaways\n5. Study Tips\nFormat with beautiful markdown.",
        ];

        $prompt = $prompts[$level] ?? $prompts['detailed'];

        return $this->callApi($prompt);
    }

    /**
     * Internal method to call Gemini API.
     */
    public function callApi(string $prompt): ?string
    {
        if (empty($this->apiKey)) {
            Log::error('Gemini API key is missing.');
            return null;
        }

        try {
            $response = Http::timeout(30)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post("{$this->baseUrl}?key={$this->apiKey}", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 4096,
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            }

            Log::error('Gemini API error: ' . $response->body());
            return null;

        }
        catch (\Exception $e) {
            Log::error('Gemini Service Exception: ' . $e->getMessage());
            return null;
        }
    }
}
