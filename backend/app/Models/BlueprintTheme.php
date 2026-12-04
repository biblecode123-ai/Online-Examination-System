<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlueprintTheme extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_id',
        'name',
        'theme_share_percentage',
    ];

    protected function casts(): array
    {
        return [
            'theme_share_percentage' => 'decimal:2',
        ];
    }

    public function blueprint(): BelongsTo
    {
        return $this->belongsTo(Blueprint::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(BlueprintCourse::class);
    }
}
