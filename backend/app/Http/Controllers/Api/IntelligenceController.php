<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Intelligence\IntelligenceService;
use Illuminate\Http\JsonResponse;

class IntelligenceController extends Controller
{
    public function __construct(
        protected IntelligenceService $service
    ) {}

    public function dashboard(): JsonResponse
    {
        return response()->json($this->service->getDashboardData());
    }
}
