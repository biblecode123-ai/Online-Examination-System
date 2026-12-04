<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\AdMedia
 *
 * @property int $id
 * @property int $ad_id
 * @property string $url
 * @property string $media_type
 * @property string|null $caption
 * @property int $sort_order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Ad $ad
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia query()
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereAdId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereCaption($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereMediaType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereSortOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|AdMedia whereUrl($value)
 * @mixin \Eloquent
 */
class AdMedia extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'ad_id',
        'url',
        'media_type',
        'caption',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function ad()
    {
        return $this->belongsTo(Ad::class);
    }
}
