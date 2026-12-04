<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\AIApiKey;
use App\Models\AIProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AIApiKeyController extends BaseController
{
    public function index(string $providerId): JsonResponse
    {
        try {
            $keys = AIApiKey::where('provider_id', $providerId)
                ->orderBy('is_backup')
                ->orderBy('priority')
                ->get()
                ->map(fn($key) => $this->formatKey($key));

            return $this->successResponse($keys, 'API keys retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load API keys', $e);
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'provider_id' => 'required|exists:ai_providers,id',
            'name' => 'required|string|max:255',
            'api_key' => 'required|string',
            'priority' => 'sometimes|integer|min:0|max:999',
            'daily_limit' => 'nullable|integer|min:1',
            'monthly_limit' => 'nullable|integer|min:1',
            'is_backup' => 'sometimes|boolean',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $provider = AIProvider::findOrFail($request->provider_id);

            $key = AIApiKey::create([
                'provider_id' => $provider->id,
                'name' => $request->name,
                'encrypted_api_key' => $request->api_key, // encrypted cast handles encryption
                'priority' => $request->input('priority', 0),
                'daily_limit' => $request->daily_limit,
                'monthly_limit' => $request->monthly_limit,
                'is_backup' => $request->boolean('is_backup', false),
                'notes' => $request->notes,
                'status' => 'active',
                'created_by' => auth()->id(),
            ]);

            return $this->successResponse($this->formatKey($key), 'API key added successfully', 201);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to add API key', $e);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'api_key' => 'sometimes|string',
            'priority' => 'sometimes|integer|min:0|max:999',
            'daily_limit' => 'nullable|integer|min:1',
            'monthly_limit' => 'nullable|integer|min:1',
            'is_backup' => 'sometimes|boolean',
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'revoked'])],
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $key = AIApiKey::findOrFail($id);

            $data = $request->except('api_key');
            if ($request->filled('api_key')) {
                $data['encrypted_api_key'] = $request->api_key; // encrypted cast handles encryption
            }

            $key->update($data);

            return $this->successResponse($this->formatKey($key), 'API key updated successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('API key not found');
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $key = AIApiKey::findOrFail($id);
            $key->delete();

            return $this->noContentResponse('API key deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('API key not found');
        }
    }

    public function toggle(string $id): JsonResponse
    {
        try {
            $key = AIApiKey::findOrFail($id);
            $newStatus = $key->status === 'active' ? 'inactive' : 'active';
            $key->update(['status' => $newStatus]);

            return $this->successResponse([
                'id' => $key->id,
                'name' => $key->name,
                'status' => $newStatus,
            ], "API key {$newStatus}");
        } catch (\Exception $e) {
            return $this->notFoundResponse('API key not found');
        }
    }

    public function test(string $id): JsonResponse
    {
        try {
            $key = AIApiKey::with('provider')->findOrFail($id);

            if (!$key->provider) {
                return $this->errorResponse('Provider not found', 404);
            }

            $decryptedKey = $key->encrypted_api_key; // encrypted cast auto-decrypts
            $baseUrl = rtrim($key->provider->base_url ?? '', '/');

            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $decryptedKey,
                    'Content-Type' => 'application/json',
                ])
                ->post($baseUrl . '/chat/completions', [
                    'model' => $key->provider->default_model ?? 'gpt-4o-mini',
                    'messages' => [['role' => 'user', 'content' => 'test']],
                    'max_tokens' => 1,
                ]);

            if ($response->successful()) {
                return $this->successResponse([
                    'status' => 'success',
                    'latency_ms' => $response->handlerStats()['total_time_us'] ?? 0 / 1000,
                ], 'API key test successful');
            }

            return $this->errorResponse("API key test failed (HTTP {$response->status()}): " . substr($response->body(), 0, 200), 400);
        } catch (\Exception $e) {
            return $this->errorResponse('API key test failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Format a key for API response (masks the actual key).
     */
    private function formatKey(AIApiKey $key): array
    {
        return [
            'id' => $key->id,
            'provider_id' => $key->provider_id,
            'name' => $key->name,
            'masked_key' => $this->maskKey($key->encrypted_api_key),
            'priority' => $key->priority,
            'daily_limit' => $key->daily_limit,
            'monthly_limit' => $key->monthly_limit,
            'used_today' => $key->used_today,
            'used_this_month' => $key->used_this_month,
            'failure_count' => $key->failure_count,
            'last_used_at' => $key->last_used_at?->toIso8601String(),
            'last_failed_at' => $key->last_failed_at?->toIso8601String(),
            'cooldown_until' => $key->cooldown_until?->toIso8601String(),
            'status' => $key->status,
            'is_backup' => $key->is_backup,
            'notes' => $key->notes,
            'is_on_cooldown' => $key->isOnCooldown(),
            'is_usable' => $key->isUsable(),
        ];
    }

    /**
     * Mask an API key for display, showing only last 4 chars.
     */
    private function maskKey(string $plaintextKey): string
    {
        try {
            $len = strlen($plaintextKey);
            if ($len <= 8) return str_repeat('*', $len - 4) . substr($plaintextKey, -4);
            return substr($plaintextKey, 0, 4) . str_repeat('*', $len - 8) . substr($plaintextKey, -4);
        } catch (\Exception $e) {
            return '****';
        }
    }
}
