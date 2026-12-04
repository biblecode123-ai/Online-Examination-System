<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyMaterial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class StudyMaterialController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = StudyMaterial::with(['course', 'chapter', 'topic', 'subTopic', 'creator'])->where('is_active', true);

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $materials = $query->latest()->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $materials
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'type' => 'required|in:blueprint,short_note,book,other',
            'level' => 'nullable|in:department,course,chapter,topic,sub_topic',
            'status' => 'nullable|in:published,draft,archived',
            'material_type' => 'required|in:pdf,doc,docx,ppt,pptx,txt,zip,image,video,youtube_link,other',
            'file' => 'required_if:material_type,pdf,doc,docx,ppt,pptx,txt,zip,image,video|file|max:51200',
            'material_url' => 'required_if:material_type,youtube_link|url',
            'youtube_id' => 'nullable|string',
            'video_duration' => 'nullable|integer',
            'course_id' => 'required|exists:courses,id',
            'department_id' => 'nullable|exists:departments,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'nullable|boolean',
            'is_recommended' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation error',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        // Hierarchy validation
        if (!empty($data['chapter_id']) && empty($data['course_id'])) {
            return response()->json(['success' => false, 'errors' => ['chapter_id' => ['course_id is required when chapter_id is provided']]], 422);
        }
        if (!empty($data['topic_id']) && empty($data['chapter_id'])) {
            return response()->json(['success' => false, 'errors' => ['topic_id' => ['chapter_id is required when topic_id is provided']]], 422);
        }
        if (!empty($data['sub_topic_id']) && empty($data['topic_id'])) {
            return response()->json(['success' => false, 'errors' => ['sub_topic_id' => ['topic_id is required when sub_topic_id is provided']]], 422);
        }

        // Store file if provided
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileName = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $filePath = $file->storeAs('study_materials', $fileName, 'public');

            $data['file_path'] = $filePath;
            $data['original_filename'] = $file->getClientOriginalName();
            $data['file_extension'] = $file->getClientOriginalExtension();
            $data['file_size'] = $file->getSize();
        }

        $data['created_by'] = auth()->id();
        $data['is_active'] = $data['is_active'] ?? true;

        $material = StudyMaterial::create($data);

        return response()->json([
            'success' => true,
            'message' => 'Study material uploaded successfully',
            'data' => $material->load(['course', 'chapter', 'topic', 'subTopic', 'creator'])
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(StudyMaterial $studyMaterial)
    {
        if (!$studyMaterial->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Material not found or inactive'
            ], 404);
        }

        $studyMaterial->load(['course', 'chapter', 'topic', 'subTopic', 'creator']);

        return response()->json([
            'success' => true,
            'data' => $studyMaterial
        ]);
    }

    /**
     * Download the specified resource file.
     */
    public function download(StudyMaterial $studyMaterial)
    {
        if (!$studyMaterial->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Material not found or inactive'
            ], 404);
        }

        if (!Storage::disk('public')->exists($studyMaterial->file_path)) {
            return response()->json([
                'success' => false,
                'message' => 'File not found on server'
            ], 404);
        }

        // Increment download count
        $studyMaterial->increment('download_count');

        // Return file download
        return Storage::disk('public')->download(
            $studyMaterial->file_path, 
            $studyMaterial->original_filename ?? 'download.' . $studyMaterial->file_extension
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, StudyMaterial $studyMaterial)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'type' => 'sometimes|in:blueprint,short_note,book,other',
            'level' => 'sometimes|in:department,course,chapter,topic,sub_topic',
            'status' => 'sometimes|in:published,draft,archived',
            'course_id' => 'sometimes|required|exists:courses,id',
            'chapter_id' => 'nullable|exists:chapters,id',
            'topic_id' => 'nullable|exists:topics,id',
            'sub_topic_id' => 'nullable|exists:sub_topics,id',
            'content' => 'nullable|string',
            'is_active' => 'sometimes|boolean',
            'is_recommended' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        // Hierarchy validation
        if (!empty($data['chapter_id']) && empty($data['course_id']) && empty($studyMaterial->course_id)) {
            return response()->json(['success' => false, 'errors' => ['chapter_id' => ['course_id is required when chapter_id is provided']]], 422);
        }
        if (!empty($data['topic_id']) && empty($data['chapter_id']) && empty($studyMaterial->chapter_id)) {
            return response()->json(['success' => false, 'errors' => ['topic_id' => ['chapter_id is required when topic_id is provided']]], 422);
        }
        if (!empty($data['sub_topic_id']) && empty($data['topic_id']) && empty($studyMaterial->topic_id)) {
            return response()->json(['success' => false, 'errors' => ['sub_topic_id' => ['topic_id is required when sub_topic_id is provided']]], 422);
        }

        $studyMaterial->update($data);

        return response()->json([
            'success' => true,
            'message' => 'Study material updated successfully',
            'data' => $studyMaterial->load(['course', 'chapter', 'topic', 'subTopic', 'creator'])
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(StudyMaterial $studyMaterial)
    {
        if (Storage::disk('public')->exists($studyMaterial->file_path)) {
            Storage::disk('public')->delete($studyMaterial->file_path);
        }

        $studyMaterial->delete();

        return response()->json([
            'success' => true,
            'message' => 'Study material deleted successfully'
        ]);
    }
}
