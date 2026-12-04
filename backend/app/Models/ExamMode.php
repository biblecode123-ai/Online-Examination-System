<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\ExamMode
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ExamAttempt> $examAttempts
 * @property-read int|null $exam_attempts_count
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode query()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamMode whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class ExamMode extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'description',
    ];

    /**
     * Get all exam attempts using this mode.
     */
    public function examAttempts()
    {
        return $this->hasMany(ExamAttempt::class, 'exam_mode_id');
    }
}
