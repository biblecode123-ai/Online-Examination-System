<?php

namespace App\Services\AIImport;

use App\Models\AIApiKey;
use App\Models\AIFeatureRoute;
use App\Models\AIProvider;
use App\Models\AIRequestLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AIProviderManager
{
    // Legacy single-provider properties (kept for backward compatibility)
    private string $provider;
    private string $model;
    private float $temperature;
    private int $maxTokens;
    private int $retryCount;

    // Failover chain: array of ['provider' => AIProvider, 'key' => AIApiKey]
    private array $failoverChain = [];

    // Which provider/model actually succeeded last
    private string $lastUsedProvider = '';
    private string $lastUsedModel = '';

    private bool $initialized = false;

    // Logging context — set by the caller before calling generate*()
    private ?string $feature = null;
    private ?int $userId = null;

    // Resolved feature route (if one exists for $this->feature)
    private ?AIFeatureRoute $activeRoute = null;

    private const RETRYABLE_HTTP_STATUSES = [402, 429, 500, 502, 503, 504];

    public function __construct(?string $provider = null, ?string $model = null)
    {
        $this->provider = $provider ?? '';
        $this->model = $model ?? '';
    }

    private function initialize(): void
    {
        if ($this->initialized) {
            return;
        }

        $this->provider = $this->provider ?: (string) SystemSetting::get('ai_import_provider', 'openrouter');
        $this->model = $this->model ?: (string) SystemSetting::get('ai_import_model', 'openai/gpt-4o-mini');
        $this->temperature = (float) SystemSetting::get('ai_import_temperature', config('services.ai_import.temperature', 0.3));
        $this->maxTokens = (int) SystemSetting::get('ai_import_max_tokens', config('services.ai_import.max_tokens', 4000));
        $this->retryCount = (int) SystemSetting::get('ai_import_retry_count', config('services.ai_import.retry_count', 3));

        $this->failoverChain = $this->buildFailoverChain();
        $this->initialized = true;
    }

    /**
     * Build a priority-ordered failover chain from the database.
     * Falls back to the legacy SystemSetting-based config if DB tables are empty.
     *
     * If a feature route is configured for the current feature, the chain is
     * filtered to only include the route's primary and fallback providers.
     */
    private function buildFailoverChain(): array
    {
        $chain = [];

        try {
            // Tier 1: Use the ai_providers + ai_api_keys tables (multi-provider failover)
            // The seeder never sets 'enabled', so also match NULL (no explicit value)
            $providers = AIProvider::where(function ($q) {
                    $q->where('enabled', true)->orWhereNull('enabled');
                })
                ->orderBy('priority')
                ->get();

            foreach ($providers as $provider) {
                $keys = AIApiKey::where('provider_id', $provider->id)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('cooldown_until')
                          ->orWhere('cooldown_until', '<=', now());
                    })
                    ->orderBy('is_backup')      // primary keys first
                    ->orderBy('priority')        // then by priority
                    ->orderBy('failure_count')    // fewest failures first
                    ->get();

                foreach ($keys as $key) {
                    if ($key->hasExceededDailyLimit()) {
                        continue;
                    }
                    $chain[] = [
                        'provider' => $provider,
                        'key'      => $key,
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('AIProviderManager: Failed to load providers from DB, falling back to SystemSettings: ' . $e->getMessage());
        }

        // If the DB returned nothing, fall back: scan ALL known SystemSetting keys
        // and use the first non-empty one (the user may have stored their key under
        // any provider — e.g. 'ai_api_key' for NVIDIA even when provider slug differs)
        if (empty($chain)) {
            $legacyEntry = $this->buildLegacyFallback();
            if ($legacyEntry !== null) {
                $chain[] = $legacyEntry;
            }
        }

        // Apply feature routing: if a route exists for this feature, filter the
        // chain to only include the route's primary and fallback providers.
        $chain = $this->applyFeatureRoute($chain);

        return $chain;
    }

    /**
     * If a feature route is configured for the current feature, filter the
     * chain to only include the route's primary and fallback providers.
     */
    private function applyFeatureRoute(array $chain): array
    {
        if ($this->feature === null) {
            return $chain;
        }

        try {
            $route = AIFeatureRoute::where('feature', $this->feature)
                ->where('enabled', true)
                ->first();

            if (!$route) {
                return $chain;
            }

            $this->activeRoute = $route;

            $allowedIds = collect([
                $route->primary_provider_id,
                $route->fallback_provider_id,
            ])->filter()->unique()->values()->all();

            if (empty($allowedIds)) {
                // Route exists but has no providers defined — use full chain as fallback
                return $chain;
            }

            $filtered = array_filter($chain, function ($entry) use ($allowedIds) {
                $providerId = $entry['provider']?->id;
                return $providerId !== null && in_array($providerId, $allowedIds, true);
            });

            $filtered = array_values($filtered);

            if (empty($filtered)) {
                // Route providers exist but have no active keys — log a warning
                Log::warning("AI feature route '{$this->feature}' has providers but no active keys available. Falling back to full chain.");
                return $chain;
            }

            // Reorder: primary first, fallback second
            usort($filtered, function ($a, $b) use ($route) {
                $aIsPrimary = $a['provider']?->id === $route->primary_provider_id;
                $bIsPrimary = $b['provider']?->id === $route->primary_provider_id;
                return $bIsPrimary <=> $aIsPrimary; // true first
            });

            Log::info("AI feature route '{$this->feature}' active: " .
                count($filtered) . " provider(s) in chain");

            return $filtered;
        } catch (\Throwable $e) {
            Log::warning('AIProviderManager: Failed to apply feature route: ' . $e->getMessage());
            return $chain;
        }
    }

    /**
     * Get the active feature route (if one was resolved during chain building).
     */
    public function getActiveRoute(): ?AIFeatureRoute
    {
        return $this->activeRoute;
    }

    /**
     * Fall back to SystemSetting keys, scanning all known providers for the first
     * non-empty key. Auto-detects the provider from the key prefix so NVIDIA keys
     * (nvapi-) go to NVIDIA's endpoint, OpenAI keys (sk-) go to OpenAI, etc.
     */
    private function buildLegacyFallback(): ?array
    {
        $providerConfigs = [
            'openai'     => ['key' => 'ai_api_key',           'baseUrl' => 'https://api.openai.com/v1/',           'models' => ['gpt-4o-mini', 'gpt-4o']],
            'openrouter' => ['key' => 'openrouter_api_key',   'baseUrl' => 'https://openrouter.ai/api/v1/',         'models' => ['openai/gpt-4o-mini', 'deepseek/deepseek-chat-v3-0324:free']],
            'gemini'     => ['key' => 'gemini_api_key',       'baseUrl' => 'https://generativelanguage.googleapis.com/', 'models' => ['gemini-2.0-flash', 'gemini-1.5-flash']],
            'claude'     => ['key' => 'claude_api_key',       'baseUrl' => 'https://api.anthropic.com/',            'models' => ['claude-sonnet-4-20250514', 'claude-3-haiku-20240307']],
        ];

        // Additional providers that share the 'ai_api_key' SystemSetting but need
        // different base URLs. These are checked by key prefix if no exact match found.
        $keyDetectProviders = [
            [
                'prefix'  => 'nvapi-',
                'slug'    => 'nvidia',
                'baseUrl' => 'https://integrate.api.nvidia.com/v1/',
                'models'  => [config('services.openai.model', 'nvidia/llama-3.3-nemotron-super-49b-v1.5'), 'meta/llama-3.1-8b-instruct'],
            ],
        ];

        foreach ($providerConfigs as $slug => $config) {
            $dbKey = SystemSetting::get($config['key']);
            $apiKey = (!empty($dbKey)) ? (string) $dbKey : (string) config("services.{$slug}.key", '');
            if (!empty($apiKey)) {
                // Auto-detect key type: if the key prefix matches a known non-standard provider, use that instead
                foreach ($keyDetectProviders as $detect) {
                    if (str_starts_with($apiKey, $detect['prefix'])) {
                        $this->provider = $detect['slug'];
                        $this->model = $detect['models'][0];
                        return [
                            'provider' => null,
                            'key'      => null,
                            'slug'     => $detect['slug'],
                            'model'    => $detect['models'][0],
                            'apiKey'   => $apiKey,
                            'baseUrl'  => $detect['baseUrl'],
                        ];
                    }
                }
                // Standard provider
                $this->provider = $slug;
                $this->model = $config['models'][0];
                return [
                    'provider' => null,
                    'key'      => null,
                    'slug'     => $slug,
                    'model'    => $config['models'][0],
                    'apiKey'   => $apiKey,
                    'baseUrl'  => $config['baseUrl'],
                ];
            }
        }

        return null;
    }

    /**
     * Resolve the API key using legacy SystemSetting-based logic.
     */
    private function resolveLegacyApiKey(): string
    {
        return match ($this->provider) {
            'openrouter' => (string) SystemSetting::get('openrouter_api_key', config('services.openrouter.key', '')),
            'openai'     => (string) SystemSetting::get('ai_api_key', config('services.openai.key', '')),
            'gemini'     => (string) SystemSetting::get('gemini_api_key', config('services.gemini.key', '')),
            'claude'     => (string) SystemSetting::get('claude_api_key', config('services.claude.key', '')),
            default      => '',
        };
    }

    private function resolveBaseUrl(): string
    {
        return match ($this->provider) {
            'openrouter' => 'https://openrouter.ai/api/v1/',
            'openai'     => 'https://api.openai.com/v1/',
            'gemini'     => 'https://generativelanguage.googleapis.com/',
            'claude'     => 'https://api.anthropic.com/',
            default      => 'https://api.openai.com/v1/',
        };
    }

    // ── Public API ──────────────────────────────────────────────────────

    /**
     * Set the feature name for request logging (e.g. 'visualization', 'explanation').
     * Rebuilds the failover chain so feature-route filtering is applied.
     */
    public function setFeature(string $feature): self
    {
        $this->initialize();
        $this->feature = $feature;
        // Rebuild chain so applyFeatureRoute() uses the correct feature name
        $this->failoverChain = $this->buildFailoverChain();
        return $this;
    }

    /**
     * Set the user ID for request logging.
     */
    public function setUserId(?int $userId): self
    {
        $this->userId = $userId;
        return $this;
    }

    /**
     * Check if at least one provider/key is configured.
     */
    public function isConfigured(): bool
    {
        $this->initialize();
        return !empty($this->failoverChain);
    }

    /**
     * Get the name of the provider that last succeeded.
     */
    public function getProviderName(): string
    {
        $this->initialize();
        if ($this->lastUsedProvider) {
            return $this->lastUsedProvider;
        }
        // Try DB-based chain entry first
        $first = $this->failoverChain[0] ?? null;
        if ($first) {
            return $first['slug'] ?? $first['provider']?->slug ?? $this->provider;
        }
        return $this->provider;
    }

    /**
     * Get the model name of the provider that last succeeded.
     */
    public function getModelName(): string
    {
        $this->initialize();
        if ($this->lastUsedModel) {
            return $this->lastUsedModel;
        }
        // Try DB-based chain entry first
        $first = $this->failoverChain[0] ?? null;
        if ($first) {
            return $first['model'] ?? $first['provider']?->default_model ?? $this->model;
        }
        return $this->model;
    }

    /**
     * Generate a structured (JSON-parsed) response from the AI provider.
     * Tries each provider/key in the failover chain until one succeeds.
     */
    public function generateStructuredResponse(string $systemPrompt, string $userPrompt): array
    {
        $this->initialize();
        $result = $this->callWithFailover($systemPrompt, $userPrompt, true);
        return $result;
    }

    /**
     * Generate a response from the AI provider and parse as JSON.
     * Same as generateStructuredResponse — alias used by VisualizationService.
     */
    public function generateResponse(string $systemPrompt, string $userPrompt): array
    {
        $this->initialize();
        return $this->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate a raw text response (no JSON parsing).
     * Used by services that need freeform text like explanations.
     */
    public function generateText(string $systemPrompt, string $userPrompt): string
    {
        $this->initialize();
        $result = $this->callWithFailover($systemPrompt, $userPrompt, false);
        return $result['content'] ?? '';
    }

    // ── Core failover logic ────────────────────────────────────────────

    /**
     * Try each provider/key in the failover chain.
     * The chain is already sorted by (priority, is_backup, failure_count).
     */
    private function callWithFailover(string $systemPrompt, string $userPrompt, bool $parseJson = false): array
    {
        if (empty($this->failoverChain)) {
            $this->writeRequestLog(null, null, 'failed', 'No AI providers or API keys configured', 0);
            throw new \RuntimeException('No AI providers or API keys configured. Add a key in Admin > Settings > AI.');
        }

        $startTime = microtime(true);
        $lastException = null;

        foreach ($this->failoverChain as $index => $entry) {
            $attemptStart = microtime(true);

            try {
                $response = $this->callSingleProvider($entry, $systemPrompt, $userPrompt);
                $elapsedMs = (int) round((microtime(true) - $attemptStart) * 1000);
                $rawContent = $this->extractContent($response);

                if ($parseJson) {
                    $parsed = $this->parseJsonResponse($rawContent);
                    // Record success with timing
                    $this->recordSuccess($entry, $elapsedMs);
                    $this->lastUsedProvider = $entry['slug'] ?? $entry['provider']?->slug ?? 'unknown';
                    $this->lastUsedModel = $entry['model'] ?? $entry['provider']?->default_model ?? 'unknown';
                    return $parsed;
                }

                $this->recordSuccess($entry, $elapsedMs);
                return ['content' => $rawContent];

            } catch (\Throwable $e) {
                $elapsedMs = (int) round((microtime(true) - $attemptStart) * 1000);
                $lastException = $e;
                $this->recordFailure($entry, $e, $elapsedMs);

                $slug = $entry['slug'] ?? $entry['provider']?->slug ?? 'unknown';
                Log::warning("AI failover: {$slug} failed — trying next. Error: " . $e->getMessage());

                // Non-retryable status? Don't try other keys for the same provider
                $status = $this->extractHttpStatus($e->getMessage());
                if ($status !== null && !in_array($status, self::RETRYABLE_HTTP_STATUSES)) {
                    // Non-retryable (e.g. 400 bad request, 401 auth) — skip rest of this provider
                    // But other providers with different keys might work
                    continue;
                }

                continue; // Try next provider/key
            }
        }

        $totalElapsed = (int) round((microtime(true) - $startTime) * 1000);
        $this->writeRequestLog(
            null,
            null,
            'failed',
            'All AI providers exhausted: ' . ($lastException?->getMessage() ?? 'Unknown'),
            $totalElapsed
        );

        throw new \RuntimeException(
            'All AI providers exhausted. Last error: ' . ($lastException?->getMessage() ?? 'Unknown')
        );
    }

    /**
     * Call a single provider/key entry.
     */
    private function callSingleProvider(array $entry, string $systemPrompt, string $userPrompt): array
    {
        // Database-backed entry
        if (isset($entry['provider']) && $entry['provider'] !== null) {
            /** @var AIProvider $provider */
            $provider = $entry['provider'];
            /** @var AIApiKey $key */
            $key = $entry['key'];

            $decryptedKey = $key->encrypted_api_key; // encrypted cast auto-decrypts
            $baseUrl = rtrim($provider->base_url ?? '', '/');
            $model = $provider->default_model ?? 'gpt-4o-mini';

            return $this->callHttpApi(
                $baseUrl . '/chat/completions',
                $decryptedKey,
                $model,
                $systemPrompt,
                $userPrompt
            );
        }

        // Legacy SystemSetting-based entry
        $baseUrl = rtrim($entry['baseUrl'] ?? '', '/');
        $model = $entry['model'] ?? $this->model;
        $apiKey = $entry['apiKey'] ?? '';

        if ($this->provider === 'gemini') {
            return $this->callGeminiApi($systemPrompt, $userPrompt, $model, $apiKey);
        }

        return $this->callHttpApi(
            $baseUrl . '/chat/completions',
            $apiKey,
            $model,
            $systemPrompt,
            $userPrompt
        );
    }

    /**
     * Make an HTTP call to an OpenAI-compatible chat completions endpoint.
     */
    private function callHttpApi(
        string $url,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt
    ): array {
        $response = Http::timeout(60)
            ->withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
                'HTTP-Referer'  => config('app.url', 'https://ofijan.com'),
            ])
            ->post($url, [
                'model'       => $model,
                'temperature' => $this->temperature,
                'max_tokens'  => $this->maxTokens,
                'messages'    => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ]);

        if ($response->failed()) {
            $body = $response->body();
            Log::error("AI API Error: URL: {$url}, Status: {$response->status()}, Body: {$body}");
            throw new \RuntimeException("AI API error (HTTP {$response->status()}): {$body}");
        }

        return $response->json();
    }

    /**
     * Special handler for Google Gemini (different API format).
     */
    private function callGeminiApi(
        string $systemPrompt,
        string $userPrompt,
        string $model,
        string $apiKey
    ): array {
        $response = Http::timeout(60)
            ->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $systemPrompt . "\n\n" . $userPrompt]]],
                    ],
                    'generationConfig' => [
                        'temperature'    => $this->temperature,
                        'maxOutputTokens' => $this->maxTokens,
                    ],
                ]
            );

        if ($response->failed()) {
            throw new \RuntimeException("Gemini API error (HTTP {$response->status()}): " . $response->body());
        }

        // Convert Gemini response format to unified format
        $text = $response->json('candidates.0.content.parts.0.text', '');
        return [
            'choices' => [
                ['message' => ['content' => $text]],
            ],
        ];
    }

    /**
     * Extract content string from a unified response array.
     */
    private function extractContent(array $response): string
    {
        return $response['choices'][0]['message']['content'] ?? '';
    }

    /**
     * Parse JSON from the response content, handling markdown code fences.
     */
    private function parseJsonResponse(string $content): array
    {
        $content = trim($content);

        // Strip markdown code fences
        if (str_starts_with($content, '```')) {
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
            $content = preg_replace('/\s*```$/', '', $content);
            $content = trim($content);
        }

        $parsed = json_decode($content, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            // Try harder: extract the first JSON object from arbitrary text
            if (preg_match('/\{[\s\S]*\}/', $content, $matches)) {
                $parsed = json_decode($matches[0], true);
            }
        }

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($parsed)) {
            throw new \RuntimeException('Invalid JSON response from AI provider. Parse error: ' . json_last_error_msg());
        }

        return $parsed;
    }

    /**
     * Extract HTTP status code from an error message.
     */
    private function extractHttpStatus(string $message): ?int
    {
        if (preg_match('/HTTP (\d{3})/', $message, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    /**
     * Record a successful API call against a provider/key.
     */
    private function recordSuccess(array $entry, int $elapsedMs): void
    {
        $provider = $entry['provider'] ?? null;
        $key = $entry['key'] ?? null;

        if ($key !== null) {
            try {
                $key->increment('used_today');
                $key->increment('used_this_month');
                $key->update(['last_used_at' => now()]);
            } catch (\Throwable $e) {
                // Non-critical logging failure
            }
        }

        $this->writeRequestLog($provider, $key, 'success', null, $elapsedMs);
    }

    /**
     * Write a row to the ai_request_logs table.
     */
    private function writeRequestLog(
        ?AIProvider $provider,
        ?AIApiKey $apiKey,
        string $status,
        ?string $errorMessage,
        int $latencyMs
    ): void {
        try {
            $model = $provider?->default_model
                ?? $apiKey?->provider?->default_model
                ?? $this->model;

            AIRequestLog::create([
                'user_id'         => $this->userId,
                'feature'         => $this->feature,
                'provider_id'     => $provider?->id ?? $apiKey?->provider_id,
                'api_key_id'      => $apiKey?->id,
                'model'           => $model,
                'request_tokens'  => 0,   // We don't count tokens for now; could extract from API response
                'response_tokens' => 0,
                'total_tokens'    => 0,
                'latency_ms'      => $latencyMs,
                'status'          => $status,
                'error_message'   => $errorMessage,
                'cached'          => false,
                'estimated_cost'  => 0,   // Could compute from token count * rate
            ]);
        } catch (\Throwable $e) {
            // Non-critical — logging should never break AI generation
            Log::warning('Failed to write AIRequestLog: ' . $e->getMessage());
        }
    }

    /**
     * Record a failure against a provider/key.
     * Applies exponential cooldown so the key is skipped for future requests.
     *
     * Does NOT write an AIRequestLog entry — intermediate provider attempts in
     * the failover chain are internal retries. Only the final "all exhausted"
     * error writes a log row, so dashboard counts aren't inflated by failover.
     */
    private function recordFailure(array $entry, \Throwable $exception, int $elapsedMs): void
    {
        if (isset($entry['key']) && $entry['key'] !== null) {
            try {
                $failureCount = $entry['key']->failure_count + 1;

                // Exponential cooldown: 30s, 2min, 5min, 10min, 30min cap
                $cooldownMinutes = min(30, match (true) {
                    $failureCount <= 1 => 0.5,
                    $failureCount <= 3 => 2,
                    $failureCount <= 5 => 5,
                    $failureCount <= 10 => 10,
                    default => 30,
                });

                $entry['key']->update([
                    'failure_count'   => $failureCount,
                    'last_failed_at'  => now(),
                    'cooldown_until'  => now()->addMinutes($cooldownMinutes),
                ]);
            } catch (\Throwable $e) {
                // Non-critical logging failure
            }
        }
    }
}
