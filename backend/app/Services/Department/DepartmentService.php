<?php

namespace App\Services\Department;

use App\Models\Department;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class DepartmentService
{
    /**
     * Get all departments for dropdowns (unpaginated).
     */
    public function listAll()
    {
        return Department::orderBy('name', 'asc')->get();
    }

    /**
     * Get paginated departments with college and exam counts.
     */
    public function getPaginated(int $perPage = 10): LengthAwarePaginator
    {
        return Department::with('college')->withCount('exams')->paginate($perPage);
    }

    /**
     * Get departments filtered by college with exam counts.
     */
    public function getByCollege(int $collegeId, int $perPage = 10): LengthAwarePaginator
    {
        return Department::where('college_id', $collegeId)
            ->withCount('exams')
            ->paginate($perPage);
    }

    /**
     * Get a single department with college and exams.
     */
    public function findById(int $id): Department
    {
        return Department::with(['college', 'exams'])->findOrFail($id);
    }

    /**
     * Create a new department.
     */
    public function create(array $data): Department
    {
        return Department::create($data);
    }

    /**
     * Update an existing department.
     */
    public function update(int $id, array $data): Department
    {
        $department = Department::findOrFail($id);
        $department->update($data);

        return $department;
    }

    /**
     * Delete a department.
     */
    public function delete(int $id): bool
    {
        $department = Department::findOrFail($id);

        return $department->delete();
    }
}
