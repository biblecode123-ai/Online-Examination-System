<?php

namespace App\Http\Controllers\Api\V1\Reading;

use App\Http\Controllers\Controller;
use App\Services\ReadingSessionService;
use Illuminate\Http\Request;

class ReadingSessionController extends Controller
{
    private ReadingSessionService $service;

    public function __construct(ReadingSessionService $service)
    {
        $this->service = $service;
    }

    public function start(Request $request)
    {
        $request->validate(['study_material_id' => 'required|exists:study_materials,id']);
        return response()->json($this->service->startSession($request->study_material_id));
    }

    public function heartbeat(Request $request, int $id)
    {
        $request->validate(['elapsed_seconds' => 'required|integer|min:0|max:60']);
        return response()->json($this->service->heartbeat($id, $request->elapsed_seconds));
    }

    public function end(Request $request, int $id)
    {
        $request->validate(['progress_percent' => 'required|integer|min:0|max:100']);
        return response()->json($this->service->endSession($id, $request->progress_percent));
    }
}
