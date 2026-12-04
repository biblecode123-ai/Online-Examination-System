<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\Milestone
 *
 * @property int $id
 * @property int $encoder_id
 * @property string $title
 * @property string|null $description
 * @property string $target_type
 * @property int $target_count
 * @property int $current_count
 * @property \Illuminate\Support\Carbon $period_start
 * @property \Illuminate\Support\Carbon $period_end
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\User $encoder
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone query()
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereCurrentCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereEncoderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone wherePeriodEnd($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone wherePeriodStart($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereTargetCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereTargetType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Milestone whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Milestone extends Model
{
    use HasFactory;

    protected $fillable = [
        'encoder_id',
        'title',
        'description',
        'target_type',
        'target_count',
        'current_count',
        'period_start',
        'period_end',
        'status',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function encoder()
    {
        return $this->belongsTo(User::class, 'encoder_id');
    }

    /**
     * Check if the milestone is active based on current date.
     */
    public function isActive(): bool
    {
        $now = now();
        return $this->status === 'active' &&
               $now->between($this->period_start, $this->period_end);
    }
}
