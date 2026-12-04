<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\TemplateCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TemplateCategoryController extends BaseController
{
    public function index(): JsonResponse
    {
        $categories = TemplateCategory::withCount('templates')
            ->paginate(10);

        $categories->getCollection()->transform(function ($category) {
            return [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'templates_count' => $category->templates_count,
            ];
        });

        return $this->paginatedResponse($categories);
    }

    public function show(int $id): JsonResponse
    {
        $category = TemplateCategory::withCount('templates')->find($id);

        if (!$category) {
            return $this->notFoundResponse('Category not found');
        }

        return $this->successResponse([
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'description' => $category->description,
            'templates_count' => $category->templates_count,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'slug' => 'nullable|string|unique:template_categories,slug',
        ]);

        if (!isset($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $category = TemplateCategory::create($validated);

        return $this->createdResponse($category, 'Category created successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $category = TemplateCategory::find($id);

        if (!$category) {
            return $this->notFoundResponse('Category not found');
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'slug' => 'sometimes|required|string|unique:template_categories,slug,' . $id,
        ]);

        $category->update($validated);

        return $this->successResponse($category, 'Category updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $category = TemplateCategory::find($id);

        if (!$category) {
            return $this->notFoundResponse('Category not found');
        }

        if ($category->templates()->count() > 0) {
            return $this->errorResponse('Cannot delete category with existing templates', 422);
        }

        $category->delete();

        return $this->noContentResponse('Category deleted successfully');
    }
}
