<?php

namespace App\Services;

use App\Jobs\ExtractMaterialContent;
use App\Models\StudyMaterial;
use App\Models\StudyPlanTarget;
use App\Models\Course;
use App\Models\Chapter;
use App\Models\Topic;
use App\Models\SubTopic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StudyMaterialService
{
    /**
     * Upload and create a new study material.
     *
     * @param array $data
     * @param int $userId
     * @return StudyMaterial
     */
    public function uploadMaterial(array $data, int $userId): StudyMaterial
    {
        $filePath = null;
        $materialType = $data['material_type'] ?? 'pdf';
        
        // Handle file upload
        if (isset($data['file']) && $data['file']) {
            $file = $data['file'];
            $originalFilename = $file->getClientOriginalName();
            $fileExtension = $file->getClientOriginalExtension();
            $fileSize = $file->getSize();
            
            $fileName = Str::uuid() . '.' . $fileExtension;
            $filePath = $file->storeAs('study-materials', $fileName, 'public');
        } elseif (isset($data['material_url'])) {
            $filePath = $data['material_url'];
            $originalFilename = $data['title'] ?? 'External Material';
            $fileExtension = null;
            $fileSize = null;
        } else {
            throw new \InvalidArgumentException('Either file or material_url is required');
        }

        // Handle YouTube ID
        $youtubeId = null;
        if ($materialType === 'youtube_link' && isset($data['youtube_id'])) {
            $youtubeId = $data['youtube_id'];
        }

        $material = StudyMaterial::create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'type' => $data['type'] ?? 'short_note',
            'material_type' => $materialType,
            'youtube_id' => $youtubeId,
            'file_path' => $filePath,
            'material_url' => $data['material_url'] ?? null,
            'original_filename' => $originalFilename ?? null,
            'file_extension' => $fileExtension ?? null,
            'file_size' => $fileSize ?? null,
            'video_duration' => $data['video_duration'] ?? null,
            'course_id' => $data['course_id'] ?? null,
            'chapter_id' => $data['chapter_id'] ?? null,
            'topic_id' => $data['topic_id'] ?? null,
            'sub_topic_id' => $data['sub_topic_id'] ?? null,
            'content' => $data['content'] ?? null,
            'created_by' => $userId,
            'is_active' => $data['is_active'] ?? true,
            'is_recommended' => $data['is_recommended'] ?? false,
        ]);

        // Dispatch content extraction job for supported types
        if (in_array($materialType, ['pdf', 'doc', 'docx', 'txt']) && $filePath) {
            ExtractMaterialContent::dispatch($material);
        }

        return $material;
    }

    /**
     * Get recommended materials based on study plan target hierarchy.
     *
     * @param StudyPlanTarget $target
     * @param int $limit
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getRecommendedMaterials(StudyPlanTarget $target, int $limit = 10)
    {
        $materials = collect();
        
        // Priority 1: SubTopic level (most specific)
        if ($target->sub_topic_id) {
            $subTopicMaterials = StudyMaterial::where('sub_topic_id', $target->sub_topic_id)
                ->where('is_active', true)
                ->orderBy('is_recommended', 'desc')
                ->orderBy('rating', 'desc')
                ->limit($limit)
                ->get();
            
            $materials = $materials->concat($subTopicMaterials);
        }

        // Priority 2: Topic level
        if ($target->topic_id && $materials->count() < $limit) {
            $remaining = $limit - $materials->count();
            $existingIds = $materials->pluck('id')->toArray();
            
            $topicMaterials = StudyMaterial::where('topic_id', $target->topic_id)
                ->where('is_active', true)
                ->whereNotIn('id', $existingIds)
                ->orderBy('is_recommended', 'desc')
                ->orderBy('rating', 'desc')
                ->limit($remaining)
                ->get();
            
            $materials = $materials->concat($topicMaterials);
        }

        // Priority 3: Chapter level
        if ($target->chapter_id && $materials->count() < $limit) {
            $remaining = $limit - $materials->count();
            $existingIds = $materials->pluck('id')->toArray();
            
            $chapterMaterials = StudyMaterial::where('chapter_id', $target->chapter_id)
                ->where('is_active', true)
                ->whereNotIn('id', $existingIds)
                ->orderBy('is_recommended', 'desc')
                ->orderBy('rating', 'desc')
                ->limit($remaining)
                ->get();
            
            $materials = $materials->concat($chapterMaterials);
        }

        // Priority 4: Course level
        if ($target->course_id && $materials->count() < $limit) {
            $remaining = $limit - $materials->count();
            $existingIds = $materials->pluck('id')->toArray();
            
            $courseMaterials = StudyMaterial::where('course_id', $target->course_id)
                ->where('is_active', true)
                ->whereNotIn('id', $existingIds)
                ->orderBy('is_recommended', 'desc')
                ->orderBy('rating', 'desc')
                ->limit($remaining)
                ->get();
            
            $materials = $materials->concat($courseMaterials);
        }

        return $materials;
    }

    /**
     * Get recommended materials for a specific hierarchy level.
     *
     * @param array $filters
     * @param int $limit
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getMaterialsByHierarchy(array $filters, int $limit = 10)
    {
        $query = StudyMaterial::where('is_active', true);

        if (isset($filters['sub_topic_id'])) {
            $query->where('sub_topic_id', $filters['sub_topic_id']);
        } elseif (isset($filters['topic_id'])) {
            $query->where('topic_id', $filters['topic_id']);
        } elseif (isset($filters['chapter_id'])) {
            $query->where('chapter_id', $filters['chapter_id']);
        } elseif (isset($filters['course_id'])) {
            $query->where('course_id', $filters['course_id']);
        }

        return $query->orderBy('is_recommended', 'desc')
            ->orderBy('rating', 'desc')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Search study materials across multiple fields.
     *
     * @param string $searchTerm
     * @param array $filters
     * @param int $perPage
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function searchMaterials(string $searchTerm, array $filters = [], int $perPage = 20)
    {
        $query = StudyMaterial::where('is_active', true);

        // Search across multiple fields
        $query->where(function ($q) use ($searchTerm) {
            $q->where('title', 'like', "%{$searchTerm}%")
              ->orWhere('description', 'like', "%{$searchTerm}%")
              ->orWhere('content', 'like', "%{$searchTerm}%")
              ->orWhere('extracted_content', 'like', "%{$searchTerm}%")
              ->orWhere('cleaned_content', 'like', "%{$searchTerm}%");
        });

        // Apply hierarchy filters
        if (isset($filters['sub_topic_id'])) {
            $query->where('sub_topic_id', $filters['sub_topic_id']);
        }
        if (isset($filters['topic_id'])) {
            $query->where('topic_id', $filters['topic_id']);
        }
        if (isset($filters['chapter_id'])) {
            $query->where('chapter_id', $filters['chapter_id']);
        }
        if (isset($filters['course_id'])) {
            $query->where('course_id', $filters['course_id']);
        }

        // Apply type filters
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['material_type'])) {
            $query->where('material_type', $filters['material_type']);
        }

        return $query->orderBy('is_recommended', 'desc')
            ->orderBy('rating', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Get materials for weak area recommendations based on performance.
     *
     * @param array $weakAreas
     * @param int $limit
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getWeakAreaRecommendations(array $weakAreas, int $limit = 20)
    {
        $materials = collect();
        $existingIds = [];

        foreach ($weakAreas as $weakArea) {
            if ($materials->count() >= $limit) break;

            $query = StudyMaterial::where('is_active', true)
                ->whereNotIn('id', $existingIds);

            // Apply hierarchy filter based on weak area level
            if (isset($weakArea['sub_topic_id'])) {
                $query->where('sub_topic_id', $weakArea['sub_topic_id']);
            } elseif (isset($weakArea['topic_id'])) {
                $query->where('topic_id', $weakArea['topic_id']);
            } elseif (isset($weakArea['chapter_id'])) {
                $query->where('chapter_id', $weakArea['chapter_id']);
            } elseif (isset($weakArea['course_id'])) {
                $query->where('course_id', $weakArea['course_id']);
            }

            $areaMaterials = $query->orderBy('is_recommended', 'desc')
                ->orderBy('rating', 'desc')
                ->limit($limit - $materials->count())
                ->get();

            $materials = $materials->concat($areaMaterials);
            $existingIds = array_merge($existingIds, $areaMaterials->pluck('id')->toArray());
        }

        return $materials;
    }

    /**
     * Update material statistics.
     *
     * @param StudyMaterial $material
     * @param string $action
     * @return void
     */
    public function updateStatistics(StudyMaterial $material, string $action): void
    {
        switch ($action) {
            case 'view':
                $material->increment('view_count');
                break;
            case 'download':
                $material->increment('download_count');
                break;
        }
    }

    /**
     * Get materials by type.
     *
     * @param string $type
     * @param array $filters
     * @param int $perPage
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getMaterialsByType(string $type, array $filters = [], int $perPage = 20)
    {
        $query = StudyMaterial::where('type', $type)
            ->where('is_active', true);

        // Apply hierarchy filters
        if (isset($filters['department_id'])) {
            $query->whereHas('course.departments', function ($q) use ($filters) {
                $q->where('departments.id', $filters['department_id']);
            });
        }
        if (isset($filters['sub_topic_id'])) {
            $query->where('sub_topic_id', $filters['sub_topic_id']);
        }
        if (isset($filters['topic_id'])) {
            $query->where('topic_id', $filters['topic_id']);
        }
        if (isset($filters['chapter_id'])) {
            $query->where('chapter_id', $filters['chapter_id']);
        }
        if (isset($filters['course_id'])) {
            $query->where('course_id', $filters['course_id']);
        }

        return $query->orderBy('is_recommended', 'desc')
            ->orderBy('rating', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Get all short notes.
     *
     * @param array $filters
     * @param int $perPage
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function getShortNotes(array $filters = [], int $perPage = 20)
    {
        return $this->getMaterialsByType('short_note', $filters, $perPage);
    }
}
