<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ledger row per (question, user, notification_type): the idempotency
 * record for Workflow B (new-question Telegram notifications). The DB unique
 * constraint — not application logic — guarantees a student is never notified
 * twice about the same question.
 *
 * @property int $id
 * @property int $question_id
 * @property int $user_id
 * @property int|null $department_id
 * @property string $telegram_chat_id
 * @property string $notification_type
 * @property string $status pending|sending|sent|failed|skipped
 * @property int $attempts
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property string|null $telegram_message_id
 * @property string|null $error_message
 */
class TelegramQuestionDelivery extends Model
{
    protected $fillable = [
        'question_id',
        'user_id',
        'department_id',
        'telegram_chat_id',
        'notification_type',
        'status',
        'attempts',
        'sent_at',
        'telegram_message_id',
        'error_message',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
