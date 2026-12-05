<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A Word (.docx) uploaded for import into a teacher real exam.
 */
class DocxImport extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'uploaded_by',
        'original_filename',
        'size',
        'storage_path',
        'status',
        'stats',
        'warnings',
        'settings',
        'error',
        'extracted_at',
        'imported_at',
    ];

    protected $casts = [
        'exam_id' => 'integer',
        'uploaded_by' => 'integer',
        'size' => 'integer',
        'stats' => 'array',
        'warnings' => 'array',
        'settings' => 'array',
        'extracted_at' => 'datetime',
        'imported_at' => 'datetime',
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function questions()
    {
        return $this->hasMany(DocxImportQuestion::class)->orderBy('position');
    }
}
