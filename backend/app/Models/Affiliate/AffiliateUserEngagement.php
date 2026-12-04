<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateUserEngagement extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_user_engagements';

    protected $fillable = [
        'user_id',
        'promoter_id',
        'engagement_date',
        'sessions',
        'page_views',
        'study_minutes',
        'exams_started',
        'exams_completed',
        'questions_answered',
        'videos_watched',
        'return_visit',
        'engagement_score',
    ];

    protected $casts = [
        'engagement_date' => 'date',
        'sessions' => 'integer',
        'page_views' => 'integer',
        'study_minutes' => 'integer',
        'exams_started' => 'integer',
        'exams_completed' => 'integer',
        'questions_answered' => 'integer',
        'videos_watched' => 'integer',
        'return_visit' => 'boolean',
        'engagement_score' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }
}
