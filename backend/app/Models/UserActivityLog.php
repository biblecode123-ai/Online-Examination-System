<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\UserActivityLog
 *
 * @property int $id
 * @property int $user_id
 * @property string $activity_type
 * @property int|null $reference_id
 * @property string|null $description
 * @property string|null $user_agent
 * @property string|null $ip_address
 * @property string|null $session_id
 * @property int|null $duration_seconds
 * @property array|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\User $student
 */
class UserActivityLog extends Model
{
    use HasFactory;

    protected $table = 'user_activity_logs';

    protected $fillable = [
        'user_id',
        'activity_type',
        'reference_id',
        'description',
        'activity_description',
        'ip_address',
        'user_agent',
        'session_id',
        'duration_seconds',
        'metadata',
    ];

    protected $casts = [
        'reference_id' => 'integer',
        'duration_seconds' => 'integer',
        'metadata' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the student (user) associated with this activity log.
     * Alias for user() relationship - used by controllers.
     */
    /** The study material (short note) this event refers to, when any. */
    public function note()
    {
        return $this->belongsTo(\App\Models\StudyMaterial::class, 'reference_id');
    }
    public function student()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
