<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Template;
use App\Models\TemplateCategory;
use App\Models\TemplateDownload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class TemplateController extends BaseController
{
    public function index(): JsonResponse
    {
        $templates = Template::with('category')
            ->select('id', 'title', 'description', 'category_id', 'preview_images', 'is_premium', 'downloads_count', 'created_at')
            ->paginate(10);

        $templates->getCollection()->transform(function ($template) {
            return [
                'id' => $template->id,
                'title' => $template->title,
                'description' => $template->description,
                'category' => $template->category ? $template->category->name : 'Uncategorized',
                'preview_images' => $template->getPreviewImagesArray(),
                'is_premium' => $template->is_premium,
                'downloads_count' => $template->downloads_count,
                'created_at' => $template->created_at,
            ];
        });

        return $this->paginatedResponse($templates);
    }

    public function show(int $id): JsonResponse
    {
        $template = Template::with('category')->find($id);

        if (!$template) {
            return $this->notFoundResponse('Template not found');
        }

        return $this->successResponse([
            'id' => $template->id,
            'title' => $template->title,
            'description' => $template->description,
            'category' => [
                'id' => $template->category->id,
                'name' => $template->category->name,
            ],
            'preview_images' => $template->getPreviewImagesArray(),
            'is_premium' => $template->is_premium,
            'downloads_count' => $template->downloads_count,
            'created_at' => $template->created_at,
        ]);
    }

    public function getByCategory(int $categoryId): JsonResponse
    {
        $category = TemplateCategory::find($categoryId);

        if (!$category) {
            return $this->notFoundResponse('Category not found');
        }

        $templates = Template::where('category_id', $categoryId)
            ->select('id', 'title', 'description', 'preview_images', 'is_premium', 'downloads_count', 'created_at')
            ->paginate(10);

        $templates->getCollection()->transform(function ($template) {
            return [
                'id' => $template->id,
                'title' => $template->title,
                'description' => $template->description,
                'preview_images' => $template->getPreviewImagesArray(),
                'is_premium' => $template->is_premium,
                'downloads_count' => $template->downloads_count,
                'created_at' => $template->created_at,
            ];
        });

        return $this->successResponse([
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
            ],
            'templates' => $templates,
        ]);
    }

    public function download(int $id): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse('Authentication required');
        }

        $template = Template::find($id);

        if (!$template) {
            return $this->notFoundResponse('Template not found');
        }

        if ($template->is_premium) {
            if (!$user->isPremium()) {
                return $this->forbiddenResponse('This is a premium template. Please upgrade your subscription to download.');
            }
        }

        $filePath = $template->file_path;
        if (!Storage::exists($filePath)) {
            return $this->notFoundResponse('Template file not found');
        }

        try {
            TemplateDownload::create([
                'user_id' => $user->id,
                'template_id' => $template->id,
                'downloaded_at' => now(),
            ]);

            $template->incrementDownloads();
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            // User already downloaded this template
        }

        return $this->successResponse([
            'template_id' => $template->id,
            'title' => $template->title,
            'file_url' => route('templates.download.file', ['id' => $template->id]),
        ], 'Download ready');
    }

    public function downloadFile(int $id)
    {
        $user = Auth::user();

        if (!$user) {
            abort(401, 'Authentication required');
        }

        $template = Template::find($id);

        if (!$template) {
            abort(404, 'Template not found');
        }

        if ($template->is_premium && !$user->isPremium()) {
            abort(403, 'Premium subscription required');
        }

        $hasDownloaded = TemplateDownload::where('user_id', $user->id)
            ->where('template_id', $id)
            ->exists();

        if (!$hasDownloaded) {
            abort(403, 'Download not authorized. Use the download endpoint first.');
        }

        $filePath = $template->file_path;

        if (!Storage::exists($filePath)) {
            abort(404, 'File not found');
        }

        return Storage::download($filePath, $template->title . '.pptx');
    }

    public function getUserDownloads(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse('Authentication required');
        }

        $downloads = TemplateDownload::with('template.category')
            ->where('user_id', $user->id)
            ->orderBy('downloaded_at', 'desc')
            ->paginate(10);

        $downloads->getCollection()->transform(function ($download) {
            return [
                'template_id' => $download->template_id,
                'title' => $download->template->title,
                'category' => $download->template->category->name,
                'preview_images' => $download->template->getPreviewImagesArray(),
                'downloaded_at' => $download->downloaded_at,
            ];
        });

        return $this->paginatedResponse($downloads);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:template_categories,id',
            'is_premium' => 'boolean',
            'file' => 'required|file|max:20480',
            'preview_images' => 'nullable|array',
            'preview_images.*' => 'image|max:5120',
        ]);

        $data = $request->except(['file', 'preview_images']);

        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('templates', 'public');
            $data['file_path'] = $path;
        }

        $previewPaths = [];
        if ($request->hasFile('preview_images')) {
            foreach ($request->file('preview_images') as $image) {
                $previewPaths[] = $image->store('templates/previews', 'public');
            }
        }
        $data['preview_images'] = $previewPaths;

        $template = Template::create($data);

        return $this->createdResponse($template, 'Template uploaded successfully');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $template = Template::find($id);

        if (!$template) {
            return $this->notFoundResponse('Template not found');
        }

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'sometimes|required|exists:template_categories,id',
            'is_premium' => 'boolean',
            'file' => 'nullable|file|max:20480',
            'preview_images' => 'nullable|array',
            'preview_images.*' => 'image|max:5120',
        ]);

        $data = $request->except(['file', 'preview_images']);

        if ($request->hasFile('file')) {
            if ($template->file_path) {
                Storage::disk('public')->delete($template->file_path);
            }
            $data['file_path'] = $request->file('file')->store('templates', 'public');
        }

        if ($request->hasFile('preview_images')) {
            if ($template->preview_images) {
                foreach ($template->preview_images as $oldPath) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            $previewPaths = [];
            foreach ($request->file('preview_images') as $image) {
                $previewPaths[] = $image->store('templates/previews', 'public');
            }
            $data['preview_images'] = $previewPaths;
        }

        $template->update($data);

        return $this->successResponse($template, 'Template updated successfully');
    }

    public function destroy(int $id): JsonResponse
    {
        $template = Template::find($id);

        if (!$template) {
            return $this->notFoundResponse('Template not found');
        }

        if ($template->file_path) {
            Storage::disk('public')->delete($template->file_path);
        }

        if ($template->preview_images) {
            foreach ($template->preview_images as $path) {
                Storage::disk('public')->delete($path);
            }
        }

        $template->delete();

        return $this->noContentResponse('Template deleted successfully');
    }
}
