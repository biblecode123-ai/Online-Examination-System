<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\AIProvider;
use App\Services\AI\AIHealthMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AIProviderController extends BaseController
{
    protected AIHealthMonitor $healthMonitor;

    public function __construct(AIHealthMonitor $healthMonitor)
    {
        $this->healthMonitor = $healthMonitor;
    }

    public function index(): JsonResponse
    {
        try {
            $providers = AIProvider::withCount('apiKeys')
                ->orderBy('priority')
                ->get()
                ->map(function ($provider) {
                    return [
                        'id' => $provider->id,
                        'name' => $provider->name,
                        'slug' => $provider->slug,
                        'website' => $provider->website,
                        'base_url' => $provider->base_url,
                        'default_model' => $provider->default_model,
                        'priority' => $provider->priority,
                        'enabled' => $provider->enabled,
                        'health_status' => $provider->health_status,
                        'description' => $provider->description,
                        'api_keys_count' => $provider->api_keys_count,
                        'supports' => $this->getSupportsList($provider),
                    ];
                });

            return $this->successResponse($providers, 'AI providers retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load AI providers', $e);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $provider = AIProvider::with('apiKeys')->findOrFail($id);

            return $this->successResponse([
                'id' => $provider->id,
                'name' => $provider->name,
                'slug' => $provider->slug,
                'website' => $provider->website,
                'category' => $provider->category,
                'base_url' => $provider->base_url,
                'default_model' => $provider->default_model,
                'priority' => $provider->priority,
                'supports_chat' => $provider->supports_chat,
                'supports_stream' => $provider->supports_stream,
                'supports_vision' => $provider->supports_vision,
                'supports_embeddings' => $provider->supports_embeddings,
                'supports_audio' => $provider->supports_audio,
                'supports_image_generation' => $provider->supports_image_generation,
                'supports_function_calling' => $provider->supports_function_calling,
                'supports_json' => $provider->supports_json,
                'enabled' => $provider->enabled,
                'health_status' => $provider->health_status,
                'description' => $provider->description,
                'api_keys' => $provider->apiKeys->map(fn($key) => [
                    'id' => $key->id,
                    'name' => $key->name,
                    'status' => $key->status,
                    'is_backup' => $key->is_backup,
                    'priority' => $key->priority,
                ]),
            ], 'AI provider retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('AI provider not found');
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|string|max:255',
            'base_url' => 'sometimes|string|max:500',
            'default_model' => 'sometimes|string|max:255',
            'priority' => 'sometimes|integer|min:0|max:999',
            'enabled' => 'sometimes|boolean',
            'description' => 'nullable|string',
            'supports_chat' => 'sometimes|boolean',
            'supports_stream' => 'sometimes|boolean',
            'supports_vision' => 'sometimes|boolean',
            'supports_embeddings' => 'sometimes|boolean',
            'supports_audio' => 'sometimes|boolean',
            'supports_image_generation' => 'sometimes|boolean',
            'supports_function_calling' => 'sometimes|boolean',
            'supports_json' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $provider = AIProvider::findOrFail($id);
            $provider->update($request->all());

            return $this->successResponse($provider, 'AI provider updated successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('AI provider not found');
        }
    }

    public function toggle(string $id): JsonResponse
    {
        try {
            $provider = AIProvider::findOrFail($id);
            $provider->update(['enabled' => !$provider->enabled]);

            return $this->successResponse([
                'id' => $provider->id,
                'enabled' => $provider->fresh()->enabled,
            ], $provider->enabled ? 'AI provider enabled' : 'AI provider disabled');
        } catch (\Exception $e) {
            return $this->notFoundResponse('AI provider not found');
        }
    }

    public function testConnection(string $id): JsonResponse
    {
        try {
            $provider = AIProvider::findOrFail($id);
            $result = $this->healthMonitor->checkProvider($provider);

            return $this->successResponse($result, 'Connection test completed');
        } catch (\Exception $e) {
            return $this->errorResponse('Connection test failed: ' . $e->getMessage(), 500);
        }
    }

    public function healthCheck(string $id): JsonResponse
    {
        try {
            $provider = AIProvider::findOrFail($id);
            $result = $this->healthMonitor->checkProvider($provider);

            return $this->successResponse($result, 'Health check completed');
        } catch (\Exception $e) {
            return $this->errorResponse('Health check failed: ' . $e->getMessage(), 500);
        }
    }

    public function healthCheckAll(): JsonResponse
    {
        try {
            $results = $this->healthMonitor->checkAll();

            return $this->successResponse($results, 'Health check completed for all providers');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Health check failed', $e);
        }
    }

    private function getSupportsList(AIProvider $provider): array
    {
        $supports = [];
        if ($provider->supports_chat) $supports[] = 'Chat';
        if ($provider->supports_stream) $supports[] = 'Streaming';
        if ($provider->supports_vision) $supports[] = 'Vision';
        if ($provider->supports_embeddings) $supports[] = 'Embeddings';
        if ($provider->supports_audio) $supports[] = 'Audio';
        if ($provider->supports_image_generation) $supports[] = 'Images';
        if ($provider->supports_function_calling) $supports[] = 'Function Calling';
        if ($provider->supports_json) $supports[] = 'JSON';
        return $supports;
    }
}
