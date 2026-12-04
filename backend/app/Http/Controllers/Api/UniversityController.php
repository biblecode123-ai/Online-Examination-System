<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\Api\V1\StoreUniversityRequest;
use App\Http\Requests\Api\V1\UpdateUniversityRequest;
use App\Http\Resources\V1\UniversityResource;
use App\Models\University;
use App\Models\UniversityGallery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class UniversityController extends BaseController
{
    public function index(Request $request)
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $query = University::query();

        $includeUnpublished = $request->boolean('include_unpublished')
            && $this->isAdminRequest($request);

        if (!$includeUnpublished) {
            $query->where(function ($q) {
                $q->where('is_published', true)->orWhereNull('is_published');
            });
        }

        if ($request->has('type')) {
            $type = $request->query('type');
            if (in_array(strtolower($type), ['public', 'private'])) {
                $query->where('institution_type', ucfirst(strtolower($type)));
            }
        }

        if ($request->has('institution_type')) {
            $type = $request->query('institution_type');
            if (in_array(strtolower($type), ['public', 'private'])) {
                $query->where('institution_type', ucfirst(strtolower($type)));
            }
        }

        if ($request->has('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name_en', 'like', "%{$search}%")
                  ->orWhere('name_am', 'like', "%{$search}%");
                if (Schema::hasColumn('universities', 'slug')) {
                    $q->orWhere('slug', 'like', "%{$search}%");
                }
            });
        }

        $sortBy = $request->query('sort_by', 'name_en');
        $sortDir = $request->query('sort_dir', 'asc');
        $allowedSorts = ['name_en', 'name_am', 'distance_from_aa_km', 'generation', 'created_at'];

        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDir === 'desc' ? 'desc' : 'asc');
        } else {
            $query->orderBy('name_en', 'asc');
        }

        try {
            if (Schema::hasTable('university_reviews') && \Schema::hasColumn('university_reviews', 'rating')) {
                $query->withCount('reviews')->withAvg('reviews', 'rating');
            }
        } catch (\Throwable $e) {
            // Silently skip if reviews table/column has schema issues
        }

        try {
            if (Schema::hasTable('campuses')) {
                $query->withCount('campuses');
            }
        } catch (\Throwable $e) {
            // Silently skip if campuses table has issues
        }

        try {
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'university_id')) {
                $query->withCount('users');
            }
        } catch (\Throwable $e) {
            // Silently skip if users table has issues
        }

        $universities = $query->paginate($perPage);

        $universities->setCollection(
            UniversityResource::collection($universities->getCollection())->collection
        );

        return $this->paginatedResponse($universities);
    }

    public function show(Request $request, string $id)
    {
        try {
            $university = $this->findUniversity($id);

            if (!$university) {
                $softDeleted = University::withTrashed()->where('id', $id)->orWhere('slug', $id)->exists();
                \Log::warning("University show failed: id={$id} not found. SoftDeleted: " . ($softDeleted ? 'true' : 'false'));
                return $this->errorResponse('University not found', 404);
            }

            if (!$this->isAdminRequest($request) && $university->is_published === false) {
                return $this->errorResponse('University not found', 404);
            }

            return $this->successResponse(
                new UniversityResource($university)
            );
        } catch (\Throwable $e) {
            \Log::error("University show failed for id={$id}: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return $this->errorResponse('University not found', 404);
        }
    }

    public function store(StoreUniversityRequest $request)
    {
        $data = $request->validated();

        // Extract file uploads before creating the university record
        $logoFile = $request->file('logo');
        $coverFile = $request->file('cover_image');
        $galleryFiles = $request->file('gallery');

        // Remove non-database fields from the data
        unset($data['gallery']);

        // Handle logo file upload
        if ($logoFile && $logoFile->isValid()) {
            $data['logo'] = app(\App\Services\ImageService::class)->upload(
                $logoFile,
                'universities/logo',
            );
        }

        // Handle cover_image file upload
        if ($coverFile && $coverFile->isValid()) {
            $data['cover_image'] = app(\App\Services\ImageService::class)->upload(
                $coverFile,
                'universities/cover',
            );
        }

        $university = University::create($data);

        // Handle gallery file uploads
        if ($galleryFiles && is_array($galleryFiles)) {
            $this->uploadGalleryImages($university, $galleryFiles);
        }

        return $this->createdResponse(
            new UniversityResource($university)
        );
    }

    public function update(UpdateUniversityRequest $request, string $id)
    {
        $university = $this->findUniversity($id);

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        $data = $request->validated();

        // Extract file uploads before updating the university record
        $logoFile = $request->file('logo');
        $coverFile = $request->file('cover_image');
        $galleryFiles = $request->file('gallery');
        $galleryRemoveIds = $data['gallery_remove_ids'] ?? [];

        // Remove non-database fields from the data
        unset($data['gallery'], $data['gallery_remove_ids']);

        // Handle logo file upload — delete old file if replacing
        if ($logoFile && $logoFile->isValid()) {
            if ($university->logo) {
                try {
                    app(\App\Services\ImageService::class)->delete($university->logo);
                } catch (\Throwable $e) {
                    \Log::warning("Failed to delete old logo for university {$id}: " . $e->getMessage());
                }
            }
            $data['logo'] = app(\App\Services\ImageService::class)->upload(
                $logoFile,
                'universities/logo',
            );
        }

        // Handle cover_image file upload — delete old file if replacing
        if ($coverFile && $coverFile->isValid()) {
            if ($university->cover_image) {
                try {
                    app(\App\Services\ImageService::class)->delete($university->cover_image);
                } catch (\Throwable $e) {
                    \Log::warning("Failed to delete old cover_image for university {$id}: " . $e->getMessage());
                }
            }
            $data['cover_image'] = app(\App\Services\ImageService::class)->upload(
                $coverFile,
                'universities/cover',
            );
        }

        $university->update($data);

        // Handle gallery image removals
        if (!empty($galleryRemoveIds) && is_array($galleryRemoveIds)) {
            $this->removeGalleryImages($university, $galleryRemoveIds);
        }

        // Handle new gallery file uploads
        if ($galleryFiles && is_array($galleryFiles)) {
            $this->uploadGalleryImages($university, $galleryFiles);
        }

        return $this->successResponse(
            new UniversityResource($university)
        );
    }

    public function destroy(string $id)
    {
        $university = $this->findUniversity($id);

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        // Clean up gallery images before deleting the university
        $this->cleanupAllGalleryImages($university);

        $university->delete();

        return $this->successResponse(null, 'University deleted successfully');
    }

    public function restore(string $id)
    {
        $query = University::withTrashed();

        if (Schema::hasColumn('universities', 'slug')) {
            $query->where('slug', $id)->orWhere('id', $id);
        } else {
            $query->where('id', $id);
        }

        $university = $query->first();

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        $university->restore();

        return $this->successResponse(
            new UniversityResource($university),
            'University restored successfully'
        );
    }

    /**
     * Upload the university logo / cover image through the CMS.
     * Accepts multipart `logo` or `cover_image` file fields.
     */
    public function uploadImage(Request $request, string $id)
    {
        $university = $this->findUniversity($id);

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        $request->validate([
            'type' => 'required|in:logo,cover_image',
            'image' => 'required|image|mimes:jpeg,png,webp|max:2048',
        ]);

        $field = $request->input('type', 'logo') === 'cover_image' ? 'cover_image' : 'logo';
        $type = $field;

        try {
            $path = app(\App\Services\ImageService::class)->upload(
                $request->file('image'),
                'universities/' . $university->id . '/' . $type,
                $university->id
            );

            $university->update([$type => $path]);

            return $this->successResponse([
                'university_id' => $university->id,
                $type => $path,
            ], 'Image uploaded successfully');
        } catch (\Throwable $e) {
            \Log::error("University image upload failed for id={$id}: " . $e->getMessage());
            return $this->serverErrorResponse('Failed to upload image');
        }
    }

    /**
     * Universities of the same institution type, excluding the current one.
     */
    public function related(Request $request, string $id)
    {
        $university = University::query()
            ->where(fn ($q) => $q->where('is_published', true)->orWhereNull('is_published'))
            ->where(function ($q) use ($id) {
                $q->where('id', $id)->orWhere('slug', $id);
            })
            ->first();

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        $related = University::query()
            ->where('id', '!=', $university->id)
            ->where(fn ($q) => $q->where('is_published', true)->orWhereNull('is_published'))
            ->when($university->institution_type, fn ($q, $type) => $q->where('institution_type', $type));

        try {
            if (Schema::hasTable('university_reviews') && \Schema::hasColumn('university_reviews', 'rating')) {
                $related->withCount('reviews')->withAvg('reviews', 'rating');
            }
        } catch (\Throwable $e) {
            // Skip review aggregation on schema issues.
        }

        $related = $related->limit(6)->get();

        return $this->successResponse(UniversityResource::collection($related));
    }

    /**
     * Structured statistics for a university — only reliable aggregates.
     */
    public function statistics(Request $request, string $id)
    {
        $query = University::query();

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'university_id')) {
            $query->withCount('users');
        }
        if (Schema::hasTable('campuses') && Schema::hasColumn('campuses', 'university_id')) {
            $query->withCount('campuses');
        }

        if (!$this->isAdminRequest($request)) {
            $query->where(fn ($q) => $q->where('is_published', true)->orWhereNull('is_published'));
        }

        try {
            if (Schema::hasTable('university_reviews') && \Schema::hasColumn('university_reviews', 'rating')) {
                $query->withCount('reviews')->withAvg('reviews', 'rating');
            }
        } catch (\Throwable $e) {
            // Skip review aggregation on schema issues.
        }

        if (is_numeric($id)) {
            $query->where('id', $id);
        } elseif (Schema::hasColumn('universities', 'slug')) {
            $query->where('slug', $id);
        } else {
            $query->where('id', $id);
        }

        $university = $query->first();

        if (!$university) {
            return $this->errorResponse('University not found', 404);
        }

        $reviewsCount = $university->reviews_count ?? 0;

        return $this->successResponse([
            'university_id' => $university->id,
            'students_on_ofijan' => $university->users_count,
            'campuses_count' => $university->campuses_count,
            'reviews_count' => $reviewsCount,
            'average_rating' => $reviewsCount > 0 ? round((float) $university->reviews_avg_rating, 1) : null,
            'established_year' => $university->established_year,
            'generation' => $university->generation,
            'distance_from_addis' => $university->distance_from_aa_km,
            'institution_type' => $university->institution_type,
        ]);
    }

    // ─── Gallery helpers ──────────────────────────────────────────────

    /**
     * Upload gallery images and create UniversityGallery records.
     */
    private function uploadGalleryImages(University $university, array $files): void
    {
        $imageService = app(\App\Services\ImageService::class);

        // Determine the next sort_order
        $maxOrder = $university->gallery()->max('sort_order') ?? 0;

        foreach ($files as $index => $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }

            try {
                $path = $imageService->upload(
                    $file,
                    'universities/' . $university->id . '/gallery',
                );

                UniversityGallery::create([
                    'university_id' => $university->id,
                    'image_url' => $path,
                    'alt_text' => $file->getClientOriginalName(),
                    'sort_order' => $maxOrder + $index + 1,
                    'is_active' => true,
                ]);
            } catch (\Throwable $e) {
                \Log::error("Gallery image upload failed for university {$university->id}: " . $e->getMessage());
            }
        }
    }

    /**
     * Delete gallery images by ID — removes both files and records.
     */
    private function removeGalleryImages(University $university, array $ids): void
    {
        $imageService = app(\App\Services\ImageService::class);

        $galleryItems = UniversityGallery::where('university_id', $university->id)
            ->whereIn('id', $ids)
            ->get();

        foreach ($galleryItems as $item) {
            // Delete the file from storage
            if ($item->image_url) {
                try {
                    $imageService->delete($item->image_url);
                } catch (\Throwable $e) {
                    \Log::warning("Failed to delete gallery file {$item->image_url}: " . $e->getMessage());
                }
            }

            $item->delete();
        }
    }

    /**
     * Clean up all gallery images (files + records) for a university.
     * Used before hard-deleting a university.
     */
    private function cleanupAllGalleryImages(University $university): void
    {
        $imageService = app(\App\Services\ImageService::class);

        $galleryItems = UniversityGallery::where('university_id', $university->id)->get();

        foreach ($galleryItems as $item) {
            if ($item->image_url) {
                try {
                    $imageService->delete($item->image_url);
                } catch (\Throwable $e) {
                    \Log::warning("Failed to delete gallery file {$item->image_url}: " . $e->getMessage());
                }
            }
        }

        // Delete all gallery records (UniversityGallery doesn't use SoftDeletes)
        UniversityGallery::where('university_id', $university->id)->delete();
    }

    /**
     * Resolve whether the request is an admin, regardless of auth guard.
     */
    private function isAdminRequest(Request $request): bool
    {
        $user = auth('sanctum')->user() ?? $request->user();
        return (bool) ($user?->hasRole('admin') ?? false);
    }

    private function findUniversity(string $identifier)
    {
        $query = University::query()->with(['campuses', 'travelRoute.university', 'socialMediaHandles', 'gallery']);

        try {
            if (Schema::hasTable('university_reviews') && \Schema::hasColumn('university_reviews', 'rating')) {
                $query->withCount('reviews')->withAvg('reviews', 'rating');
            }
        } catch (\Throwable $e) {
            // Skip reviews aggregation on schema issues
        }

        try {
            if (Schema::hasTable('campuses')) {
                $query->withCount('campuses');
            }
        } catch (\Throwable $e) {
            // Skip campuses count on schema issues
        }

        try {
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'university_id')) {
                $query->withCount('users');
            }
        } catch (\Throwable $e) {
            // Skip users count on schema issues
        }

        if (is_numeric($identifier)) {
            $query->where('id', $identifier);
        } elseif (Schema::hasColumn('universities', 'slug')) {
            $query->where('slug', $identifier);
        } else {
            $query->where('id', $identifier);
        }

        $university = $query->first();

        if (!$university) {
            $trashed = University::withTrashed();
            if (is_numeric($identifier)) {
                $trashed->where('id', $identifier);
            } elseif (Schema::hasColumn('universities', 'slug')) {
                $trashed->where('slug', $identifier);
            } else {
                $trashed->where('id', $identifier);
            }
            $university = $trashed->first();
        }

        return $university;
    }
}
