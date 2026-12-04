<?php

namespace App\Repositories\Intelligence;

use App\Models\Intelligence\Competitor;
use Illuminate\Database\Eloquent\Collection;

class CompetitorRepository
{
    public function all(): Collection
    {
        return Competitor::all();
    }

    public function find(string $id): ?Competitor
    {
        return Competitor::find($id);
    }

    public function create(array $data): Competitor
    {
        return Competitor::create($data);
    }

    public function update(string $id, array $data): Competitor
    {
        $competitor = Competitor::findOrFail($id);
        $competitor->update($data);
        return $competitor;
    }

    public function delete(string $id): bool
    {
        $competitor = Competitor::findOrFail($id);
        return $competitor->delete();
    }
}
