<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Instruction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class InstructionController extends BaseController
{
    public function index(Request $request)
    {
        $query = Instruction::query();

        if ($request->has('context_type') && $request->has('context_id')) {
            $contextType = $request->context_type;
            // Accept both short names (e.g. "exam") and full class names (e.g. "App\Models\Exam")
            if (!str_contains($contextType, '\\')) {
                $contextType = 'App\\Models\\' . ucfirst($contextType);
                // Special case: "group" maps to QuestionGroup
                if ($request->context_type === 'group') {
                    $contextType = 'App\\Models\\QuestionGroup';
                }
            }
            $query->where('context_type', $contextType)
                  ->where('context_id', $request->context_id);
        }

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        return response()->json($query->orderBy('order_index')->get());
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'content' => 'required|string',
            'type' => 'required|in:global,exam,passage,group,question',
            'context_type' => 'nullable|string',
            'context_id' => 'nullable|integer',
            'order_index' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $instruction = Instruction::create($request->all());

        return response()->json($instruction, 201);
    }

    public function show(Instruction $instruction)
    {
        return response()->json($instruction);
    }

    public function update(Request $request, Instruction $instruction)
    {
        $validator = Validator::make($request->all(), [
            'content' => 'nullable|string',
            'type' => 'nullable|in:global,exam,passage,group,question',
            'context_type' => 'nullable|string',
            'context_id' => 'nullable|integer',
            'order_index' => 'nullable|integer',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $instruction->update($request->all());

        return response()->json($instruction);
    }

    public function destroy(Instruction $instruction)
    {
        $instruction->delete();
        return response()->json(null, 204);
    }
}
