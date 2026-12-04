<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Telegram authentication identity (source of truth for Telegram login).
 *
 * One row per Telegram identity; telegram_user_id is DB-unique so a single
 * Telegram account can never belong to two Ofijan users. The legacy
 * users.telegram_chat_id remains the notification bot's delivery target and
 * is intentionally NOT part of this identity model.
 */
class TelegramAccount extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'telegram_username',
        'telegram_first_name',
        'telegram_last_name',
        'telegram_photo_url',
        'linked_at',
        'authed_at',
    ];

    protected $casts = [
        'linked_at' => 'datetime',
        'authed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Display handle for CMS/UI: prefer @username, fall back to names.
     */
    public function displayHandle(): string
    {
        if ($this->telegram_username) {
            return '@'.$this->telegram_username;
        }

        return trim(($this->telegram_first_name ?? '').' '.($this->telegram_last_name ?? ''))
            ?: 'Telegram user '.$this->telegram_user_id;
    }
}
