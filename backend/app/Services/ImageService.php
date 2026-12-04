<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageService
{
    /**
     * Upload an image for a question.
     */
    public function uploadQuestionImage(UploadedFile $file, ?int $questionId = null): string
    {
        $folder = 'questions';

        return $this->upload($file, $folder, $questionId);
    }

    /**
     * Upload multiple images for a question.
     */
    public function uploadQuestionImages(array $files, ?int $questionId = null): array
    {
        $urls = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $urls[] = $this->uploadQuestionImage($file, $questionId);
            }
        }

        return $urls;
    }

    /**
     * Upload an image to the specified folder.
     */
    public function upload(UploadedFile $file, string $folder, ?int $entityId = null): string
    {
        $filename = $this->generateFilename($file);

        // If we have an entity ID, create a subfolder
        if ($entityId) {
            $path = "{$folder}/{$entityId}";
        } else {
            $path = $folder;
        }

        // Store the file
        $storedPath = $file->storeAs($path, $filename, 'public');

        return $storedPath;
    }

    /**
     * Upload an image or video for an ad.
     */
    public function uploadAdMedia(UploadedFile $file, ?int $adId = null): string
    {
        $folder = 'ads';
        return $this->upload($file, $folder, $adId);
    }

    /**
     * Upload multiple images/videos for an ad.
     */
    public function uploadAdMediaFiles(array $files, ?int $adId = null): array
    {
        $urls = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $urls[] = $this->uploadAdMedia($file, $adId);
            }
        }
        return $urls;
    }

    /**
     * Delete an image.
     */
    public function delete(string $path): bool
    {
        return Storage::disk('public')->delete($path);
    }

    /**
     * Delete multiple images.
     */
    public function deleteMany(array $paths): bool
    {
        return Storage::disk('public')->delete($paths);
    }

    /**
     * Generate a unique filename.
     */
    protected function generateFilename(UploadedFile $file): string
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $slug = Str::slug($originalName);
        $timestamp = time();
        $random = Str::random(8);

        return "{$slug}_{$timestamp}_{$random}.{$file->getClientOriginalExtension()}";
    }

    /**
     * Get the full URL for an image path.
     */
    public function getUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * Get multiple URLs for image paths.
     */
    public function getUrls(array $paths): array
    {
        return array_map(function ($path) {
            return $this->getUrl($path);
        }, $paths);
    }
}
