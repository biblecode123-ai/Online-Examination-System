<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class AIManager
{
    protected GeminiService $gemini;
    protected OpenAIService $openai;

    public function __construct(GeminiService $gemini, OpenAIService $openai)
    {
        $this->gemini = $gemini;
        $this->openai = $openai;
    }

    /**
     * Main method to enhance content with fallback logic.
     *
     * @param string $content
     * @param string $mode
     * @return array
     */
    public function enhanceContent(string $content, string $mode = 'general'): array
    {
        Log::info('AI Content Enhancement started. Attempting Gemini...');

        // 1. Try Gemini
        $result = $this->gemini->enhance($content, $mode);

        if ($result && !empty(trim($result))) {
            return [
                'success' => true,
                'provider' => 'gemini',
                'content' => $result
            ];
        }

        Log::warning('Gemini failed or returned empty. Falling back to OpenAI...');

        // 2. Try OpenAI
        $result = $this->openai->enhance($content, $mode);

        if ($result && !empty(trim($result))) {
            return [
                'success' => true,
                'provider' => 'openai',
                'content' => $result
            ];
        }

        Log::error('All AI providers failed to enhance content.');

        return [
            'success' => false,
            'message' => 'Both AI services failed to enhance the content. Please try again later.'
        ];
    }
}
