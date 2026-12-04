<?php

namespace App\Services\Intelligence;

use App\Repositories\Intelligence\CompetitorRepository;
use App\Models\Intelligence\Competitor;
use Illuminate\Database\Eloquent\Collection;

class CompetitorService
{
    public function __construct(
        protected CompetitorRepository $repository
    ) {}

    public function getAll(): Collection
    {
        return $this->repository->all();
    }

    public function getById(string $id): ?Competitor
    {
        return $this->repository->find($id);
    }

    public function create(array $data): Competitor
    {
        return $this->repository->create($data);
    }

    public function update(string $id, array $data): Competitor
    {
        return $this->repository->update($id, $data);
    }

    public function delete(string $id): bool
    {
        return $this->repository->delete($id);
    }
}
