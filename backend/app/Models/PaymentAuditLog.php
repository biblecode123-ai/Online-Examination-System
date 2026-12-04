<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'payment_audit_logs';

    protected $fillable = [
        'payment_id',
        'actor_id',
        'actor_type',
        'event',
        'old_status',
        'new_status',
        'notes',
        'metadata',
        // $timestamps is disabled, so record() must be able to persist it
        // explicitly (production also has a DB-level useCurrent() default).
        'created_at',
    ];

    protected $casts = [
        'metadata'   => 'array',
        'created_at' => 'datetime',
    ];

    // ──────────────────────────────────────────────────
    // Relationships
    // ──────────────────────────────────────────────────

    public function payment(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPayment::class, 'payment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    // ──────────────────────────────────────────────────
    // Factory helper — write a log entry cleanly
    // ──────────────────────────────────────────────────

    /**
     * Create a new audit log entry.
     *
     * @param  SubscriptionPayment  $payment
     * @param  string               $event     submitted|approved|rejected|re_upload_requested|re_uploaded|screenshot_viewed
     * @param  User|null            $actor
     * @param  string               $actorType admin|student|system
     * @param  array                $extra     extra metadata
     */
    public static function record(
        SubscriptionPayment $payment,
        string $event,
        ?User $actor = null,
        string $actorType = 'system',
        array $extra = []
    ): self {
        return static::create([
            'payment_id'  => $payment->id,
            'actor_id'    => $actor?->id,
            'actor_type'  => $actorType,
            'event'       => $event,
            'old_status'  => $extra['old_status'] ?? null,
            'new_status'  => $extra['new_status'] ?? null,
            'notes'       => $extra['notes'] ?? null,
            'metadata'    => array_diff_key($extra, array_flip(['old_status', 'new_status', 'notes'])),
            'created_at'  => now(),
        ]);
    }

    // ──────────────────────────────────────────────────
    // Scopes
    // ──────────────────────────────────────────────────

    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('payment_id', $paymentId);
    }

    public function scopeByEvent($query, string $event)
    {
        return $query->where('event', $event);
    }

    // ──────────────────────────────────────────────────
    // Readable event label
    // ──────────────────────────────────────────────────

    public function getEventLabelAttribute(): string
    {
        return match ($this->event) {
            'submitted'             => 'Payment Submitted',
            'approved'              => 'Payment Approved',
            'rejected'              => 'Payment Rejected',
            're_upload_requested'   => 'Re-upload Requested',
            're_uploaded'           => 'Receipt Re-uploaded',
            'screenshot_viewed'     => 'Receipt Viewed by Admin',
            default                 => ucfirst(str_replace('_', ' ', $this->event)),
        };
    }
}
