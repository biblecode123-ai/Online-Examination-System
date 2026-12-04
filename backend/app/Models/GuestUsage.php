<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GuestUsage extends Model
{
    protected $table = 'guest_usage';
    protected $fillable = ['guest_id', 'questions_used', 'seen_question_ids', 'fingerprint', 'ip_address'];
}
