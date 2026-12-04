<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Services\Exam\ExamStructureService;

/**
 * App\Models\ExamSection
 *
 * @property int $id
 * @property int $exam_id
 * @property string $heading_style
 * @property string $numbering_style
 * @property string $title
 * @property string|null $instructions
 * @property string $shared_material_type
 * @property string|null $shared_material_content
 * @property array|null $media_references
 * @property int $order
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam $exam
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Question> $questions
 * @property-read int|null $questions_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection query()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereHeadingStyle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereInstructions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereMediaReferences($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereNumberingStyle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereSharedMaterialContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereSharedMaterialType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamSection withoutTrashed()
 *
 * @mixin \Eloquent
 */
class ExamSection extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'exam_id',
        'heading_style',
        'numbering_style',
        'title',
        'instructions',
        'shared_material_type',
        'shared_material_content',
        'media_references',
        'order',
    ];

    protected $casts = [
        'media_references' => 'array',
        'order' => 'integer',
    ];

    /**
     * Get the exam that owns the section.
     */
    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    /**
     * Get the questions associated with this section.
     */
    public function questions()
    {
        return $this->belongsToMany(Question::class, 'section_questions', 'section_id', 'question_id')
            ->withPivot('order')
            ->orderBy('section_questions.order');
    }

    /**
     * Get the formatted heading with numbering.
     *
     * The number is the position of the section inside the exam, rendered
     * with the configured numbering style. Titles that already carry their
     * own number are never numbered twice.
     */
    public function getFormattedHeadingAttribute(): string
    {
        return ExamStructureService::heading(
            (string) $this->heading_style,
            (string) $this->numbering_style,
            (string) $this->title,
            ((int) $this->order) + 1
        );
    }

    /**
     * Scope to order sections by their order field.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('order');
    }
}
