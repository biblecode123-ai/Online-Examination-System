<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\AIFeatureRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AIFeatureRouteController extends BaseController
{
    public function index(): JsonResponse
    {
        try {
            $routes = AIFeatureRoute::with(['primaryProvider:id,name,slug', 'fallbackProvider:id,name,slug'])
                ->orderBy('feature')
                ->get();

            return $this->successResponse($routes, 'Feature routes retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load feature routes', $e);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $route = AIFeatureRoute::with(['primaryProvider', 'fallbackProvider'])->findOrFail($id);

            return $this->successResponse($route, 'Feature route retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Feature route not found');
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'feature' => 'required|string|max:100|unique:ai_feature_routes,feature',
            'primary_provider_id' => 'required|exists:ai_providers,id',
            'primary_model' => 'nullable|string|max:255',
            'fallback_provider_id' => 'nullable|exists:ai_providers,id',
            'fallback_model' => 'nullable|string|max:255',
            'temperature' => 'sometimes|numeric|min:0|max:2',
            'top_p' => 'sometimes|numeric|min:0|max:1',
            'max_tokens' => 'sometimes|integer|min:1|max:100000',
            'cache_enabled' => 'sometimes|boolean',
            'cache_minutes' => 'required_if:cache_enabled,true|integer|min:1|max:1440',
            'enabled' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $route = AIFeatureRoute::create($request->all());

            return $this->successResponse(
                $route->load(['primaryProvider:id,name,slug', 'fallbackProvider:id,name,slug']),
                'Feature route created successfully',
                201
            );
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create feature route', $e);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'feature' => ['sometimes', 'string', 'max:100', Rule::unique('ai_feature_routes', 'feature')->ignore($id)],
            'primary_provider_id' => 'sometimes|exists:ai_providers,id',
            'primary_model' => 'nullable|string|max:255',
            'fallback_provider_id' => 'nullable|exists:ai_providers,id',
            'fallback_model' => 'nullable|string|max:255',
            'temperature' => 'sometimes|numeric|min:0|max:2',
            'top_p' => 'sometimes|numeric|min:0|max:1',
            'max_tokens' => 'sometimes|integer|min:1|max:100000',
            'cache_enabled' => 'sometimes|boolean',
            'cache_minutes' => 'required_if:cache_enabled,true|integer|min:1|max:1440',
            'enabled' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $route = AIFeatureRoute::findOrFail($id);
            $route->update($request->all());

            return $this->successResponse(
                $route->load(['primaryProvider:id,name,slug', 'fallbackProvider:id,name,slug']),
                'Feature route updated successfully'
            );
        } catch (\Exception $e) {
            return $this->notFoundResponse('Feature route not found');
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $route = AIFeatureRoute::findOrFail($id);
            $route->delete();

            return $this->noContentResponse('Feature route deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Feature route not found');
        }
    }

    public function toggle(string $id): JsonResponse
    {
        try {
            $route = AIFeatureRoute::findOrFail($id);
            $route->update(['enabled' => !$route->enabled]);

            return $this->successResponse([
                'id' => $route->id,
                'feature' => $route->feature,
                'enabled' => $route->fresh()->enabled,
            ], 'Feature route toggled');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Feature route not found');
        }
    }
}
