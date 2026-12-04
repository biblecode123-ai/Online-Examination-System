<?php

namespace App\Services\Intelligence;

use App\Repositories\Intelligence\IntelligenceRepository;

class IntelligenceService
{
    public function __construct(
        protected IntelligenceRepository $repository
    ) {}

    public function getDashboardData(): array
    {
        return $this->repository->getDashboardData();
    }
}
