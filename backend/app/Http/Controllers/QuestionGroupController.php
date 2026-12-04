<?php

namespace App\Http\Controllers;

use App\Models\QuestionGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionGroupController extends Controller
{
    public function index(Request $request)
    {
        $query = QuestionGroup::query();

        if ($request->has('exam_id')) {
            $query->where('exam_id', $request->exam_id);
        }

        return response()->json($query->orderBy('order_index')->get());
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'title' => 'required|string',
            'description' => 'nullable|string',
            'order_index' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $group = QuestionGroup::create($request->all());

        return response()->json($group, 201);
    }

    public function show(QuestionGroup $questionGroup)
    {
        return response()->json($questionGroup->load(['questions', 'instructions']));
    }

    public function update(Request $request, QuestionGroup $questionGroup)
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'nullable|exists:exams,id',
            'title' => 'nullable|string',
            'description' => 'nullable|string',
            'order_index' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $questionGroup->update($request->all());

        return response()->json($questionGroup);
    }

    public function destroy(QuestionGroup $questionGroup)
    {
        $questionGroup->delete();
        return response()->json(null, 204);
    }
}
