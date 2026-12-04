<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SubscriptionPayment extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'subscription_payments';

    protected $fillable = [
        'user_id',
        'plan_id',
        'plan_name',
        'plan_price',
        'payment_account_id',
        'amount',
        'transaction_id',
        'payment_method',
        'screenshot',
        'previous_screenshot',
        'notes',
        'admin_note',
        'status',
        'rejection_reason',
        'admin_id',
        'approved_at',
        'receipt_uploaded_at',
        'payment_date',
    ];

    protected $casts = [
        // FK columns are cast to integers so strict ownership comparisons
        // (e.g. $payment->user_id !== $user->id) work on every driver.
        // SQLite returns integer columns as strings, which made the strict
        // re-upload ownership check throw "not your payment" in tests.
        'user_id'              => 'integer',
        'plan_id'              => 'integer',
        'payment_account_id'   => 'integer',
        'admin_id'             => 'integer',
        'amount'               => 'decimal:2',
        'plan_price'           => 'decimal:2',
        'approved_at'          => 'datetime',
        'receipt_uploaded_at'  => 'datetime',
        'payment_date'         => 'date',
    ];

    // ──────────────────────────────────────────────────
    // Validation helpers
    // ──────────────────────────────────────────────────

    /**
     * Unique rule for transaction_id scoped to OPEN payment requests
     * (pending / re_upload_requested) for the SAME user.
     *
     * A transaction reference is only meaningful while a request is being
     * reviewed, so an approved or rejected payment (e.g. a renewal) may reuse
     * the same reference without a confusing "already been taken" 422.
     * Different users may also share references (manual payments).
     *
     * @param  int       $userId   The student who owns the request.
     * @param  int|null  $ignoreId Optional payment id to exclude (re-upload).
     */
    public static function transactionIdUniqueRule(int $userId, ?int $ignoreId = null)
    {
        return Rule::unique('subscription_payments', 'transaction_id')
            ->where(function ($query) use ($userId, $ignoreId) {
                $query->where('user_id', $userId)
                    ->whereIn('status', ['pending', 're_upload_requested']);

                if ($ignoreId !== null) {
                    $query->where('id', '!=', $ignoreId);
                }
            });
    }

    // Custom message for the scoped transaction_id unique rule — kept in one
    // place so all validators (V1 submit-proof, V1 re-upload, legacy, FormRequest)
    // stay in sync.
    public const TX_ID_UNIQUE_MESSAGE = 'This reference number is already in use on an open payment request. Please use a different one or wait for the current request to be processed.';

    // ──────────────────────────────────────────────────
    // Valid rejection reasons (application-level enum)
    // ──────────────────────────────────────────────────

    public const REJECTION_REASONS = [
        'fake_receipt'          => 'Fake Receipt',
        'incorrect_amount'      => 'Incorrect Amount',
        'duplicate_transaction' => 'Duplicate Transaction',
        'payment_not_found'     => 'Payment Not Found',
        'other'                 => 'Other',
    ];

    // ──────────────────────────────────────────────────
    // Relationships
    // ──────────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function paymentAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentAccount::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(PaymentAuditLog::class, 'payment_id')->orderBy('created_at', 'asc');
    }

    // ──────────────────────────────────────────────────
    // Scopes
    // ──────────────────────────────────────────────────

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeReUploadRequested($query)
    {
        return $query->where('status', 're_upload_requested');
    }

    public function scopeAwaitingReview($query)
    {
        return $query->whereIn('status', ['pending', 're_upload_requested']);
    }

    // ──────────────────────────────────────────────────
    // Status helpers
    // ──────────────────────────────────────────────────

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    public function isReUploadRequested(): bool
    {
        return $this->status === 're_upload_requested';
    }

    /** Returns true if the admin can take action on this payment */
    public function isActionable(): bool
    {
        return in_array($this->status, ['pending', 're_upload_requested']);
    }

    // ──────────────────────────────────────────────────
    // Accessors
    // ──────────────────────────────────────────────────

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'pending'              => 'Pending Verification',
            'approved'             => 'Approved',
            'rejected'             => 'Rejected',
            're_upload_requested'  => 'Re-upload Requested',
            default                => 'Unknown',
        };
    }

    public function getRejectionReasonLabelAttribute(): ?string
    {
        if (!$this->rejection_reason) {
            return null;
        }
        return self::REJECTION_REASONS[$this->rejection_reason] ?? ucfirst(str_replace('_', ' ', $this->rejection_reason));
    }

    /**
     * Returns a publicly accessible URL for the receipt screenshot.
     */
    public function getScreenshotUrlAttribute(): ?string
    {
        if (!$this->screenshot) {
            return null;
        }
        return Storage::disk('public')->url($this->screenshot);
    }

    /**
     * Returns the URL of the old screenshot (preserved on re-upload).
     */
    public function getPreviousScreenshotUrlAttribute(): ?string
    {
        if (!$this->previous_screenshot) {
            return null;
        }
        return Storage::disk('public')->url($this->previous_screenshot);
    }
}
