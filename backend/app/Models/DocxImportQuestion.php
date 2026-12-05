<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One extracted question draft belonging to a DocxImport.
 */
class DocxImportQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'docx_import_id',
        'position',
        'question_type',
        'status',
        'question_id',
        'problems',
        'payload',
        'error',
        'imported_at',
    ];

    protected $casts = [
        'docx_import_id' => 'integer',
        'position' => 'integer',
        'question_id' => 'integer',
        'problems' => 'array',
        'payload' => 'array',
        'imported_at' => 'datetime',
    ];

    public function import()
    {
        return $this->belongsTo(DocxImport::class, 'docx_import_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
