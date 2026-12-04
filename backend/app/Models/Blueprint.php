<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Blueprint extends Model
{
    use HasFactory;

    protected $fillable = [
        'department_id',
        'name',
        'academic_year_ec',
        'published_date',
        'compiled_by',
        'is_active',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function themes(): HasMany
    {
        return $this->hasMany(BlueprintTheme::class);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(BlueprintArea::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BlueprintItem::class);
    }
}
