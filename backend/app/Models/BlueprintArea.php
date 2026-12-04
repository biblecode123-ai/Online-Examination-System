<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BlueprintArea extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_id',
        'course_id',
        'name',
        'description',
        'weight_percentage',
        'order_index',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'weight_percentage' => 'decimal:2',
            'order_index' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function blueprint(): BelongsTo
    {
        return $this->belongsTo(Blueprint::class);
    }

    /** The registered curriculum course this area covers (null = legacy text-only row). */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function competencies(): HasMany
    {
        return $this->hasMany(BlueprintCompetency::class);
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'blueprint_question')
            ->withPivot(['competency_id', 'weight'])
            ->withTimestamps();
    }
}
