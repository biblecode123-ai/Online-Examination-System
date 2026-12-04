<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\Topic
 *
 * @property int $id
 * @property string $topic_name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read mixed $learning_objective_count
 * @property-read mixed $prerequisite_count
 * @property-read mixed $tag_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Question> $questions
 * @property-read int|null $questions_count
 *
 * @method static \Database\Factories\TopicFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|Topic newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Topic newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Topic query()
 * @method static \Illuminate\Database\Eloquent\Builder|Topic whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Topic whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Topic whereTopicName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Topic whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Topic extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'chapter_id',
        'topic_name',
        'order_index',
        'description',
        'learning_objectives',
        'is_active',
        'sort_order',
    ];

    protected $appends = ['name'];

    protected $casts = [
        'prerequisites' => 'array',
        'learning_objectives' => 'array',
        'tags' => 'array',
        'metadata' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getNameAttribute()
    {
        return $this->topic_name;
    }

    public function questions()
    {
        return $this->hasMany(Question::class, 'topic_id');
    }

    public function chapter()
    {
        return $this->belongsTo(Chapter::class);
    }

    public function subtopics()
    {
        return $this->hasMany(Subtopic::class)->orderBy('sort_order');
    }

    public function studyMaterials()
    {
        return $this->hasMany(StudyMaterial::class);
    }

        /**
         * Get question count for this topic.
         */
        public function getQuestionCountAttribute()
        {
            return $this->questions()->count();
        }

        public function category()
        {
            return $this->belongsTo(ExamCategory::class);
        }

        // Accessor for tag_count
        public function getTagCountAttribute()
        {
            return is_array($this->tags) ? count($this->tags) : 0;
        }

        // Accessor for prerequisite_count
        public function getPrerequisiteCountAttribute()
        {
            return is_array($this->prerequisites) ? count($this->prerequisites) : 0;
        }

        // Accessor for learning_objective_count
        public function getLearningObjectiveCountAttribute()
        {
            return is_array($this->learning_objectives) ? count($this->learning_objectives) : 0;
        }
}
