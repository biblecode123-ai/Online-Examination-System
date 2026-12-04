<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class University extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name_am',
        'name_en',
        'slug',
        'logo',
        'cover_image',
        'city',
        'region',
        'address',
        'latitude',
        'longitude',
        'email',
        'phone',
        'phone_alternative',
        'short_name',
        'description',
        'history',
        'mission',
        'vision',
        'institution_type',
        'generation',
        'distance_from_aa_km',
        'weather_description',
        'cafe_quality_info',
        'restroom_condition',
        'utilities_status',
        'cost_of_living_index',
        'official_website',
        'general_notes',
        'is_published',
        'established_year',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (University $university) {
            if (empty($university->slug)) {
                $university->slug = $university->generateUniqueSlug();
            }
        });

        static::updating(function (University $university) {
            if ($university->isDirty('name_en') && empty($university->slug)) {
                $university->slug = $university->generateUniqueSlug();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function campuses(): HasMany
    {
        return $this->hasMany(Campus::class);
    }

    public function gallery(): HasMany
    {
        return $this->hasMany(UniversityGallery::class)
            ->where('is_active', true)
            ->orderBy('sort_order');
    }

    public function travelRoute(): HasOne
    {
        return $this->hasOne(TravelRoute::class);
    }

    public function socialMediaHandles(): HasMany
    {
        return $this->hasMany(SocialMediaHandle::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(UniversityReview::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function getNameAttribute(): string
    {
        return $this->name_en ?? $this->name_am ?? '';
    }

    private function generateUniqueSlug(): string
    {
        $slug = Str::slug($this->name_en);
        $originalSlug = $slug;
        $counter = 1;

        while (static::withTrashed()->where('slug', $slug)->where('id', '!=', $this->id)->exists()) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
