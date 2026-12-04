<?php

namespace App\Services\College;

use App\Models\College;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CollegeService
{
    /**
     * Get all colleges for dropdowns (unpaginated).
     */
    public function listAll()
    {
        return College::orderBy('name', 'asc')->get();
    }

    /**
     * Get paginated colleges with department counts.
     */
    public function getPaginated(int $perPage = 10): LengthAwarePaginator
    {
        return College::withCount('departments')->paginate($perPage);
    }

    /**
     * Get a single college with departments.
     */
    public function findById(int $id): College
    {
        $college = College::with('departments')->find($id);

        if (!$college) {
            throw new ModelNotFoundException('College not found');
        }

        return $college;
    }

    /**
     * Create a new college.
     */
    public function create(array $data): College
    {
        return College::create($data);
    }

    /**
     * Update an existing college.
     */
    public function update(int $id, array $data): College
    {
        $college = College::findOrFail($id);
        $college->update($data);

        return $college;
    }

    /**
     * Delete a college.
     */
    public function delete(int $id): bool
    {
        $college = College::findOrFail($id);

        return $college->delete();
    }
}
