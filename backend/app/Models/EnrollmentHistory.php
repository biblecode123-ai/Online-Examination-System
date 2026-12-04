<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'from_department_id',
        'from_academic_level_id',
        'from_academic_section_id',
        'from_academic_year',
        'to_department_id',
        'to_academic_level_id',
        'to_academic_section_id',
        'to_academic_year',
        'action_type',
        'reason',
        'effective_date',
        'authorized_by',
    ];

    protected $casts = [
        'effective_date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}
