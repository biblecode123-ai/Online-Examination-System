<?php

namespace App\Http\Controllers\Api\Curriculum;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TestGeneratorController extends Controller
{
    public function fromBlueprint(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => null]);
    }

    public function fromWeakness(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => null]);
    }
}
