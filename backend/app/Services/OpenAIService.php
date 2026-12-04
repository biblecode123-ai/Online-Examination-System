<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIService
{
    protected string $apiKey;
    protected string $baseUrl = 'https://api.openai.com/v1/chat/completions';

    public function __construct()
    {
        $this->apiKey = config('services.openai.key') ?? env('OPENAI_API_KEY') ?? '';
    }

    /**
     * Enhance content using OpenAI (fallback).
     *
     * @param string $content
     * @param string $mode
     * @return string|null
     */
    public function enhance(string $content, string $mode = 'general'): ?string
    {
        if (empty($this->apiKey)) {
            Log::error('OpenAI API key is missing.');
            return null;
        }

        $prompt = $this->getPrompt($mode, $content);

        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => "Bearer {$this->apiKey}",
                    'Content-Type' => 'application/json',
                ])
                ->post($this->baseUrl, [
                    'model' => 'gpt-3.5-turbo',
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'You are a professional blog editor. Output ONLY the improved blog content without any preamble.'
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt
                        ]
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 2048,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['choices'][0]['message']['content'] ?? null;
            }

            Log::error('OpenAI API error: ' . $response->body());
            return null;

        } catch (\Exception $e) {
            Log::error('OpenAI Service Exception: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get specific prompt based on mode.
     */
    protected function getPrompt(string $mode, string $content): string
    {
        $variations = [
            'seo' => "Optimize the following blog post for SEO with better headings and keywords while keeping original meaning:\n\n",
            'professional' => "Rewrite the following blog to be formal and high-quality for a business audience:\n\n",
            'shorter' => "Summarize and shorten the following while preserving key points and engagement:\n\n",
        ];

        $prefix = $variations[$mode] ?? "Improve the following blog post for clarity, grammar, and engagement:\n\n";
        return $prefix . $content;
    }
}
