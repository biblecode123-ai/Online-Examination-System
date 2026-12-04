<?php

namespace App\Http\Controllers;

use App\Http\Resources\PassageResource;
use App\Http\Resources\QuestionResource;
use App\Models\Passage;
use App\Models\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PassageController extends Controller
{
    /**
     * Display a listing of passages.
     */
    public function index()
    {
        // Don't return full content in list for performance
        $passages = Passage::select('id', 'title', 'content', 'created_at', 'updated_at')
            ->withCount('questions')
            ->orderBy('created_at', 'desc')
            ->paginate(15); // eager:ok
            
        return PassageResource::collection($passages);
    }

    /**
     * Get all passages (simple list for dropdowns).
     */
    public function listAll()
    {
        $passages = Passage::select('id', 'title')->orderBy('title', 'asc')->get();
        return response()->json([
            'success' => true,
            'data' => $passages
        ]);
    }

    /**
     * Store a newly created passage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'content' => 'required|string',
            'question_ids' => 'nullable|array',
            'question_ids.*' => 'exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($request) {
            $passage = Passage::create([
                'title' => $request->title,
                'content' => $request->content,
            ]);

            if ($request->has('question_ids')) {
                Question::whereIn('id', $request->question_ids)->update(['passage_id' => $passage->id]);
            }

            return new PassageResource($passage->load('questions'));
        });
    }

    /**
     * Display the specified passage with its questions.
     */
    public function show($id)
    {
        $passage = Passage::with(['questions.options', 'questions.topic'])->findOrFail($id);
        return new PassageResource($passage);
    }

    /**
     * Update the specified passage.
     */
    public function update(Request $request, $id)
    {
        $passage = Passage::findOrFail($id);
        
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'content' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $passage->update($request->only(['title', 'content']));
        
        return new PassageResource($passage);
    }

    /**
     * Remove the specified passage.
     */
    public function destroy($id)
    {
        $passage = Passage::findOrFail($id);
        
        // When deleting a passage, questions are automatically unlinked via DB foreign key 'set null'
        $passage->delete();
        
        return response()->json([
            'success' => true,
            'message' => 'Passage deleted successfully'
        ]);
    }

    /**
     * Get only questions for a specific passage.
     */
    public function getQuestions($id)
    {
        $passage = Passage::findOrFail($id);
        $questions = $passage->questions()->with(['options', 'topic'])->get();
        
        return QuestionResource::collection($questions);
    }
}
