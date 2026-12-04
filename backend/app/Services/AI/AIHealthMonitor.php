<?php

namespace App\Services\AI;

use App\Models\AIApiKey;
use App\Models\AIProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AIHealthMonitor
{
    /**
     * Run health checks on all enabled providers.
     */
    public function checkAll(): array
    {
        $results = [];
        $providers = AIProvider::where('enabled', true)->get();

        foreach ($providers as $provider) {
            $results[$provider->slug] = $this->checkProvider($provider);
        }

        return $results;
    }

    /**
     * Check a single provider's health.
     */
    public function checkProvider(AIProvider $provider): array
    {
        $startTime = microtime(true);
        $status = 'unknown';
        $latency = null;
        $error = null;

        try {
            // Get an active key to test with
            $key = AIApiKey::where('provider_id', $provider->id)
                ->where('status', 'active')
                ->first();

            if (!$key) {
                $status = 'no_keys';
                $error = 'No active API keys configured';
            } else {
                $decryptedKey = $key->encrypted_api_key; // encrypted cast auto-decrypts
                $baseUrl = rtrim($provider->base_url ?? '', '/');

                // Use a minimal test request
                $response = Http::timeout(10)->withHeaders([
                    'Authorization' => 'Bearer ' . $decryptedKey,
                    'Content-Type' => 'application/json',
                ])->post($baseUrl . '/chat/completions', [
                    'model' => $provider->default_model ?? 'gpt-4o-mini',
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                    'max_tokens' => 1,
                ]);

                $latency = (int) ((microtime(true) - $startTime) * 1000);

                if ($response->successful()) {
                    $status = $latency < 2000 ? 'healthy' : ($latency < 5000 ? 'degraded' : 'slow');
                } elseif ($response->status() === 401 || $response->status() === 403) {
                    $status = 'auth_error';
                    $error = 'Invalid API key';
                } else {
                    $status = 'error';
                    $error = "HTTP {$response->status()}: " . substr($response->body(), 0, 200);
                }
            }
        } catch (\Throwable $e) {
            $status = 'down';
            $error = $e->getMessage();
            $latency = (int) ((microtime(true) - $startTime) * 1000);
        }

        // Map status to health_status field values
        $healthStatus = match ($status) {
            'healthy' => 'healthy',
            'degraded', 'slow' => 'degraded',
            'no_keys', 'auth_error', 'error', 'down' => 'down',
            default => 'unknown',
        };

        $provider->update([
            'health_status' => $healthStatus,
        ]);

        Log::info("AI Health: {$provider->slug} => {$healthStatus}", [
            'latency_ms' => $latency,
            'error' => $error,
        ]);

        return [
            'provider' => $provider->slug,
            'status' => $status,
            'health_status' => $healthStatus,
            'latency_ms' => $latency,
            'error' => $error,
            'checked_at' => now()->toIso8601String(),
        ];
    }
}
