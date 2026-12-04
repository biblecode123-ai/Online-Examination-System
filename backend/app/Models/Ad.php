<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\Ad
 *
 * @property int $id
 * @property string $title
 * @property string $description
 * @property string $ad_type
 * @property string|null $media_url
 * @property string $placement
 * @property \Illuminate\Support\Carbon $start_date
 * @property \Illuminate\Support\Carbon $expiration_date
 * @property int $created_by
 * @property bool $is_active
 * @property int $slideshow_timer
 * @property bool $is_slideshow
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\User $createdBy
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\AdMedia> $media
 * @property-read int|null $media_count
 * @method static \Illuminate\Database\Eloquent\Builder|Ad newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Ad newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Ad query()
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereAdType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereExpirationDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereIsSlideshow($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereMediaUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad wherePlacement($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereSlideshowTimer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereStartDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Ad whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Ad extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'ad_type',
        'media_url',
        'placement',
        'start_date',
        'expiration_date',
        'created_by',
        'is_active',
        'slideshow_timer',
        'is_slideshow',
    ];

    protected $casts = [
        'start_date' => 'date',
        'expiration_date' => 'date',
        'is_active' => 'boolean',
        'is_slideshow' => 'boolean',
    ];

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the media for this ad.
     */
    public function media()
    {
        return $this->hasMany(AdMedia::class, 'ad_id')->orderBy('sort_order');
    }

    /**
     * Get the impressions for this ad.
     */
    public function impressions()
    {
        return $this->hasMany(AdImpression::class, 'ad_id');
    }

    /**
     * Get the total impression count.
     */
    public function getImpressionCountAttribute(): int
    {
        return $this->impressions()->count();
    }

    /**
     * Get the unique impression count.
     */
    public function getUniqueImpressionCountAttribute(): int
    {
        return $this->impressions()->where('is_unique', true)->count();
    }
}
