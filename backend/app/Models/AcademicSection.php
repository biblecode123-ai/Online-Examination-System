<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AcademicSection extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'academic_level_id',
        'name',
        'capacity',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'capacity' => 'integer',
    ];

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'academic_section_id');
    }

    public function activeEnrollmentCount(): int
    {
        return $this->enrollments()->where('enrollment_status', 'active')->count();
    }

    public function hasCapacity(): bool
    {
        if ($this->capacity === null) {
            return true;
        }
        return $this->activeEnrollmentCount() < $this->capacity;
    }
}
