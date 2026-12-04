<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudyMaterial extends Model
{
    use HasFactory;

    /**
     * Short teaser bullets for list/card UIs — never the full document.
     *
     * Derived on the fly from the note body (content → cleaned_content →
     * extracted_content, falling back to description) and hard-capped at
     * 5 lines x 140 chars, so the protected detail endpoint remains the
     * only path that can deliver complete note content.
     */
    public function getContentBulletsAttribute(): array
    {
        $source = (string) ($this->content ?: $this->cleaned_content ?: $this->extracted_content ?: $this->description ?: '');

        $lines = array_values(array_filter(
            array_map(fn ($line) => trim(strip_tags((string) $line)), preg_split('/\r\n|\r|\n/', $source) ?: []),
            fn ($line) => $line !== '',
        ));

        // Prefer lines that already look like bullets ("-", "•", "*", "1."),
        // then fill up with the remaining opening lines of the note.
        $bullets = array_values(array_filter(
            $lines,
            fn ($line) => (bool) preg_match('/^([-•*·●]|\d+[.)])/u', $line),
        ));

        foreach ($lines as $line) {
            if (count($bullets) >= 5) {
                break;
            }
            if (! in_array($line, $bullets, true)) {
                $bullets[] = $line;
            }
        }

        return array_slice(
            array_map(fn ($line) => mb_strimwidth($line, 0, 140, '…'), $bullets),
            0,
            5,
        );
    }

    protected $fillable = [
        'title',
        'description',
        'type', // 'blueprint', 'short_note', 'book', 'other'
        'level', // 'department', 'course', 'chapter', 'topic', 'sub_topic'
        'status', // 'published', 'draft', 'archived'
        'material_type', // 'pdf', 'doc', 'docx', 'txt', 'image', 'video', 'youtube_link', 'other'
        'youtube_id',
        'department_id',
        'file_path',
        'material_url',
        'original_filename',
        'file_extension',
        'file_size',
        'video_duration',
        'course_id',
        'chapter_id',
        'topic_id',
        'sub_topic_id',
        'content',
        'extracted_content',
        'cleaned_content',
        'content_indexed',
        'indexed_at',
        'created_by',
        'is_active',
        'download_count',
        'view_count',
        'total_study_time',
        'rating',
        'is_recommended',
        'audience',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_recommended' => 'boolean',
            'rating' => 'decimal:2',
            'content_indexed' => 'boolean',
            'indexed_at' => 'datetime',
            'level' => 'string',
            'status' => 'string',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Students explicitly assigned to this material (audience = specific).
     */
    public function audienceAssignments()
    {
        return $this->morphMany(AudienceAssignment::class, 'audienceable');
    }

    /**
     * Whether the given user is explicitly assigned to this material.
     */
    public function isAssignedToUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->audienceAssignments()->where('user_id', $user->id)->exists();
    }

    /**
     * Sync the assigned students (audience = specific).
     */
    public function syncAudienceUsers(array $userIds = []): void
    {
        $this->audienceAssignments()->delete();

        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $userId) {
            $this->audienceAssignments()->create(['user_id' => $userId]);
        }
    }

    public function chapter()
    {
        return $this->belongsTo(Chapter::class);
    }

    public function topic()
    {
        return $this->belongsTo(Topic::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function subTopic()
    {
        return $this->belongsTo(SubTopic::class, 'sub_topic_id');
    }

    public function studySessions()
    {
        return $this->hasMany(StudySession::class);
    }

    public function analyses()
    {
        return $this->hasMany(StudyMaterialAnalysis::class);
    }
}
