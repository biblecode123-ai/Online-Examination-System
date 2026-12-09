<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A supporting file for an incident. Files live on the private disk; the API
 * never returns a public URL, only an authorised download endpoint.
 */
class ExamIncidentEvidence extends Model
{
    protected $table = 'exam_incident_evidence';

    protected $fillable = [
        'incident_id',
        'uploaded_by',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
    ];

    protected $casts = [
        'incident_id' => 'integer',
        'uploaded_by' => 'integer',
        'file_size' => 'integer',
    ];

    /** Never expose the storage path in JSON. */
    protected $hidden = ['file_path'];

    public function incident()
    {
        return $this->belongsTo(ExamIncident::class, 'incident_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
