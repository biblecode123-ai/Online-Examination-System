<?php

namespace App\Services\AI;

use App\Models\AIApiKey;
use App\Models\AIFeatureRoute;
use App\Models\AIProvider;
use App\Models\AIRequestLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AIRouter
{
    /**
     * Route a request through the AI management system.
     *
     * @param string $feature      The feature name (e.g., 'question_analysis', 'explanation', 'import')
     * @param string $systemPrompt System prompt content
     * @param string $userPrompt   User prompt content
     * @param array  $options      Override options (temperature, max_tokens, etc.)
     * @return array
     *
     * @throws \RuntimeException
     */
    public function route(string $feature, string $systemPrompt, string $userPrompt, array $options = []): array
    {
        // 1. Load feature route configuration
        $route = $this->loadFeatureRoute($feature);

        if (!$route || !$route->enabled) {
            throw new \RuntimeException("Feature '{$feature}' is not configured or disabled.");
        }

        // 2. Check cache first if enabled
        if ($route->cache_enabled) {
            $cacheKey = $this->buildCacheKey($feature, $systemPrompt, $userPrompt, $options);
            $cached = Cache::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        $temperature = $options['temperature'] ?? $route->temperature ?? 0.7;
        $maxTokens = $options['max_tokens'] ?? $route->max_tokens ?? 2048;
        $topP = $options['top_p'] ?? $route->top_p ?? 1.0;
        $model = $options['model'] ?? $route->primary_model;

        $result = null;
        $lastError = null;

        // 3. Try primary provider with rotating keys
        try {
            $result = $this->callProviderWithKeys(
                provider: $route->primaryProvider,
                model: $model,
                systemPrompt: $systemPrompt,
                userPrompt: $userPrompt,
                temperature: $temperature,
                maxTokens: $maxTokens,
                topP: $topP,
                feature: $feature,
            );
        } catch (\Throwable $e) {
            $lastError = $e;
            Log::warning("AI Router: Primary provider failed for '{$feature}'", [
                'provider' => $route->primaryProvider?->slug,
                'error' => $e->getMessage(),
            ]);
        }

        // 4. Try fallback provider if primary failed
        if ($result === null && $route->fallbackProvider) {
            try {
                $result = $this->callProviderWithKeys(
                    provider: $route->fallbackProvider,
                    model: $options['fallback_model'] ?? $route->fallback_model,
                    systemPrompt: $systemPrompt,
                    userPrompt: $userPrompt,
                    temperature: $temperature,
                    maxTokens: $maxTokens,
                    topP: $topP,
                    feature: $feature,
                );
            } catch (\Throwable $e) {
                $lastError = $e;
                Log::warning("AI Router: Fallback provider also failed for '{$feature}'", [
                    'provider' => $route->fallbackProvider?->slug,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 5. If all failed, throw graceful error
        if ($result === null) {
            throw new \RuntimeException(
                'AI service temporarily unavailable. All providers failed for feature: ' . $feature .
                ($lastError ? '. Last error: ' . $lastError->getMessage() : '')
            );
        }

        // 6. Cache the result if caching is enabled
        if ($route->cache_enabled && isset($cacheKey)) {
            Cache::put($cacheKey, $result, now()->addMinutes($route->cache_minutes));
            $result['cached'] = false;
            $result['cache_key'] = $cacheKey;
        }

        return $result;
    }

    /**
     * Call a provider with automatic API key rotation.
     */
    private function callProviderWithKeys(
        ?AIProvider $provider,
        ?string $model,
        string $systemPrompt,
        string $userPrompt,
        float $temperature,
        int $maxTokens,
        float $topP,
        string $feature
    ): ?array {
        if (!$provider || !$provider->enabled) {
            return null;
        }

        $model = $model ?? $provider->default_model;
        $startTime = microtime(true);

        // Collect stats before processing
        $keyAttempts = 0;
        $lastError = null;

        // Load active keys ordered by priority (skip backup keys first)
        $keys = AIApiKey::where('provider_id', $provider->id)
            ->where('status', 'active')
            ->where('is_backup', false)
            ->where(function ($q) {
                $q->whereNull('cooldown_until')
                  ->orWhere('cooldown_until', '<=', now());
            })
            ->orderBy('priority')
            ->orderBy('failure_count')
            ->get();

        // If no primary keys work, include backup keys
        if ($keys->isEmpty()) {
            $keys = AIApiKey::where('provider_id', $provider->id)
                ->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('cooldown_until')
                      ->orWhere('cooldown_until', '<=', now());
                })
                ->orderBy('priority')
                ->orderBy('failure_count')
                ->get();
        }

        if ($keys->isEmpty()) {
            Log::warning("AI Router: No active keys for provider '{$provider->slug}'");
            return null;
        }

        foreach ($keys as $key) {
            $keyAttempts++;

            // Skip if key is on cooldown or exceeded daily limit
            if (!$key->isUsable()) {
                continue;
            }

            try {
                $response = $this->makeApiCall(
                    provider: $provider,
                    apiKey: $key,
                    model: $model,
                    systemPrompt: $systemPrompt,
                    userPrompt: $userPrompt,
                    temperature: $temperature,
                    maxTokens: $maxTokens,
                    topP: $topP,
                );

                $latency = (int) ((microtime(true) - $startTime) * 1000);

                // Update key usage stats
                $key->increment('used_today');
                $key->increment('used_this_month');
                $key->update([
                    'last_used_at' => now(),
                    'failure_count' => 0,
                ]);

                // Calculate estimated cost
                $inputTokens = $response['usage']['prompt_tokens'] ?? 0;
                $outputTokens = $response['usage']['completion_tokens'] ?? 0;
                $totalTokens = $response['usage']['total_tokens'] ?? ($inputTokens + $outputTokens);
                $estimatedCost = $this->estimateCost($provider->slug, $inputTokens, $outputTokens);

                // Log the request
                $this->logRequest(
                    feature: $feature,
                    providerId: $provider->id,
                    apiKeyId: $key->id,
                    model: $model,
                    inputTokens: $inputTokens,
                    outputTokens: $outputTokens,
                    totalTokens: $totalTokens,
                    latencyMs: $latency,
                    status: 'success',
                    cached: false,
                    estimatedCost: $estimatedCost,
                );

                // Extract content from provider-specific response format
                return $this->extractResponse($response, $provider->slug);

            } catch (\Throwable $e) {
                $lastError = $e;
                $statusCode = $this->extractStatusCode($e->getMessage());

                // Update failure state
                $key->increment('failure_count');
                $key->update(['last_failed_at' => now()]);

                // Apply cooldown on rate limit (429) or server errors (5xx)
                if ($statusCode === 429 || ($statusCode >= 500 && $statusCode < 600)) {
                    $key->update([
                        'cooldown_until' => now()->addMinutes(min(5 * $key->failure_count, 60)),
                    ]);
                }

                $this->logRequest(
                    feature: $feature,
                    providerId: $provider->id,
                    apiKeyId: $key->id,
                    model: $model,
                    inputTokens: 0,
                    outputTokens: 0,
                    totalTokens: 0,
                    latencyMs: (int) ((microtime(true) - $startTime) * 1000),
                    status: 'failed',
                    cached: false,
                    estimatedCost: 0,
                    errorMessage: $e->getMessage(),
                );

                Log::warning("AI Router: Key '{$key->name}' failed for provider '{$provider->slug}'", [
                    'attempt' => $keyAttempts,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * Make the actual HTTP call to the provider.
     */
    private function makeApiCall(
        AIProvider $provider,
        AIApiKey $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        float $temperature,
        int $maxTokens,
        float $topP,
    ): array {
        $baseUrl = rtrim($provider->base_url ?? '', '/');
        $decryptedKey = $apiKey->encrypted_api_key; // encrypted cast auto-decrypts

        // Gemini uses a different API structure
        if ($provider->slug === 'gemini') {
            return $this->callGemini($baseUrl, $decryptedKey, $model, $systemPrompt, $userPrompt, $temperature, $maxTokens);
        }

        // Standard OpenAI-compatible endpoint
        $url = $baseUrl . '/chat/completions';

        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userPrompt],
            ],
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'top_p' => $topP,
        ];

        $headers = [
            'Authorization' => 'Bearer ' . $decryptedKey,
            'Content-Type' => 'application/json',
        ];

        // OpenRouter needs additional headers
        if ($provider->slug === 'openrouter') {
            $headers['HTTP-Referer'] = config('app.url', 'https://ofijan.com');
            $headers['X-Title'] = config('app.name', 'Ofijan');
        }

        $timeout = (int) SystemSetting::get('ai_timeout', 60);

        $httpResponse = Http::withHeaders($headers)
            ->timeout($timeout)
            ->post($url, $payload);

        if ($httpResponse->failed()) {
            throw new \RuntimeException(
                "HTTP {$httpResponse->status()}: " . substr($httpResponse->body(), 0, 500)
            );
        }

        return $httpResponse->json();
    }

    /**
     * Call Gemini's specific API format.
     */
    private function callGemini(
        string $baseUrl,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt,
        float $temperature,
        int $maxTokens
    ): array {
        $url = rtrim($baseUrl, '/') . "/v1beta/models/{$model}:generateContent";

        $payload = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $systemPrompt . "\n\n" . $userPrompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        $timeout = (int) SystemSetting::get('ai_timeout', 60);

        $httpResponse = Http::timeout($timeout)
            ->post($url . '?key=' . $apiKey, $payload);

        if ($httpResponse->failed()) {
            throw new \RuntimeException(
                "HTTP {$httpResponse->status()}: " . substr($httpResponse->body(), 0, 500)
            );
        }

        $data = $httpResponse->json();
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

        // Normalize to OpenAI-like format
        return [
            'choices' => [
                [
                    'message' => [
                        'content' => $text,
                    ],
                ],
            ],
            'usage' => [
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
            ],
        ];
    }

    /**
     * Extract response content from provider-specific format.
     */
    private function extractResponse(array $response, string $providerSlug): array
    {
        // For Gemini, the response is already normalized
        if (isset($response['choices'][0]['message']['content'])) {
            $content = $response['choices'][0]['message']['content'] ?? '';

            // Try to parse JSON from the content
            $trimmed = trim($content);
            if (str_starts_with($trimmed, '```')) {
                $trimmed = preg_replace('/^```(?:json)?\s*/i', '', $trimmed);
                $trimmed = preg_replace('/\s*```$/', '', $trimmed);
            }

            $parsed = json_decode($trimmed, true);

            return [
                'content' => $content,
                'parsed' => $parsed,
                'raw' => $response,
                'cached' => $response['cached'] ?? false,
                'cache_key' => $response['cache_key'] ?? null,
            ];
        }

        return [
            'content' => '',
            'parsed' => null,
            'raw' => $response,
            'cached' => $response['cached'] ?? false,
            'cache_key' => $response['cache_key'] ?? null,
        ];
    }

    /**
     * Load the feature route configuration.
     */
    private function loadFeatureRoute(string $feature): ?AIFeatureRoute
    {
        return AIFeatureRoute::with(['primaryProvider', 'fallbackProvider'])
            ->where('feature', $feature)
            ->where('enabled', true)
            ->first();
    }

    /**
     * Build a cache key for the request.
     */
    private function buildCacheKey(string $feature, string $systemPrompt, string $userPrompt, array $options): string
    {
        $hash = md5($feature . '|' . $systemPrompt . '|' . $userPrompt . '|' . json_encode($options));
        return "ai_response:{$hash}";
    }

    /**
     * Log an AI request.
     */
    private function logRequest(
        string $feature,
        string $providerId,
        string $apiKeyId,
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $totalTokens,
        int $latencyMs,
        string $status,
        bool $cached,
        float $estimatedCost,
        ?string $errorMessage = null,
    ): void {
        try {
            AIRequestLog::create([
                'user_id' => auth()->id(),
                'feature' => $feature,
                'provider_id' => $providerId,
                'api_key_id' => $apiKeyId,
                'model' => $model,
                'request_tokens' => $inputTokens,
                'response_tokens' => $outputTokens,
                'total_tokens' => $totalTokens,
                'latency_ms' => $latencyMs,
                'status' => $status,
                'cached' => $cached,
                'estimated_cost' => $estimatedCost,
                'error_message' => $errorMessage,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to log AI request: ' . $e->getMessage());
        }
    }

    /**
     * Extract HTTP status code from error message.
     */
    private function extractStatusCode(string $message): ?int
    {
        if (preg_match('/HTTP (\d{3})/', $message, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * Rough cost estimation based on known pricing.
     */
    private function estimateCost(string $providerSlug, int $inputTokens, int $outputTokens): float
    {
        $rates = config('ai.cost_rates', [
            'openai' => ['input' => 0.0000025, 'output' => 0.00001],
            'gemini' => ['input' => 0.0000005, 'output' => 0.0000015],
            'groq' => ['input' => 0.0000007, 'output' => 0.000002],
            'openrouter' => ['input' => 0.000002, 'output' => 0.000008],
        ]);

        $rate = $rates[$providerSlug] ?? ['input' => 0.000002, 'output' => 0.000008];

        return ($inputTokens * $rate['input']) + ($outputTokens * $rate['output']);
    }
}
