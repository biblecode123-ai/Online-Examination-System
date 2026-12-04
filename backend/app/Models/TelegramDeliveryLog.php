<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TelegramDeliveryLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'telegram_daily_post_id',
        'department_id',
        'action',
        'request_summary',
        'response_status',
        'error_message',
    ];
}
