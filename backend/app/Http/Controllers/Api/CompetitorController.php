<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Intelligence\StoreCompetitorRequest;
use App\Http\Requests\Intelligence\UpdateCompetitorRequest;
use App\Http\Resources\CompetitorResource;
use App\Services\Intelligence\CompetitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompetitorController extends Controller
{
    public function __construct(
        protected CompetitorService $service
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return CompetitorResource::collection($this->service->getAll());
    }

    public function show(string $id): CompetitorResource
    {
        return new CompetitorResource($this->service->getById($id));
    }

    public function store(StoreCompetitorRequest $request): CompetitorResource
    {
        return new CompetitorResource($this->service->create($request->validated()));
    }

    public function update(UpdateCompetitorRequest $request, string $id): CompetitorResource
    {
        return new CompetitorResource($this->service->update($id, $request->validated()));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->delete($id);
        return response()->json(['message' => 'Competitor deleted successfully.']);
    }
}
