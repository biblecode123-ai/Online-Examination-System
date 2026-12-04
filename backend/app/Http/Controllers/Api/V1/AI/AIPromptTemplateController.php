<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\AIPromptTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AIPromptTemplateController extends BaseController
{
    public function index(): JsonResponse
    {
        try {
            $templates = AIPromptTemplate::orderBy('feature')
                ->orderBy('version', 'desc')
                ->get();

            return $this->successResponse($templates, 'Prompt templates retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load prompt templates', $e);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $template = AIPromptTemplate::findOrFail($id);

            return $this->successResponse($template, 'Prompt template retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Prompt template not found');
        }
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'feature' => 'required|string|max:100',
            'title' => 'required|string|max:255',
            'system_prompt' => 'nullable|string',
            'user_prompt' => 'nullable|string',
            'variables' => 'nullable|array',
            'variables.*' => 'string',
            'enabled' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            // Auto-increment version for the feature
            $latestVersion = AIPromptTemplate::where('feature', $request->feature)
                ->max('version') ?? 0;

            $template = AIPromptTemplate::create([
                'feature' => $request->feature,
                'title' => $request->title,
                'system_prompt' => $request->system_prompt,
                'user_prompt' => $request->user_prompt,
                'variables' => $request->variables,
                'version' => $latestVersion + 1,
                'enabled' => $request->boolean('enabled', true),
            ]);

            return $this->successResponse($template, 'Prompt template created successfully', 201);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create prompt template', $e);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'feature' => 'sometimes|string|max:100',
            'title' => 'sometimes|string|max:255',
            'system_prompt' => 'nullable|string',
            'user_prompt' => 'nullable|string',
            'variables' => 'nullable|array',
            'variables.*' => 'string',
            'enabled' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $template = AIPromptTemplate::findOrFail($id);

            $data = $request->all();
            // Don't auto-increment version on update unless explicitly requested
            if ($request->boolean('new_version', false)) {
                $latestVersion = AIPromptTemplate::where('feature', $template->feature)
                    ->max('version') ?? 0;
                $data['version'] = $latestVersion + 1;
            }

            $template->update($data);

            return $this->successResponse($template->fresh(), 'Prompt template updated successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Prompt template not found');
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $template = AIPromptTemplate::findOrFail($id);
            $template->delete();

            return $this->noContentResponse('Prompt template deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Prompt template not found');
        }
    }

    public function toggle(string $id): JsonResponse
    {
        try {
            $template = AIPromptTemplate::findOrFail($id);
            $template->update(['enabled' => !$template->enabled]);

            return $this->successResponse([
                'id' => $template->id,
                'title' => $template->title,
                'enabled' => $template->fresh()->enabled,
            ], 'Prompt template toggled');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Prompt template not found');
        }
    }
}
