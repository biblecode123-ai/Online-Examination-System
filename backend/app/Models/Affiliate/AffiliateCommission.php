<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AffiliateCommission extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'affiliate_commissions';

    protected $fillable = [
        'promoter_id',
        'type',
        'source_id',
        'source_type',
        'amount',
        'commission_rate',
        'currency',
        'status',
        'description',
        'admin_notes',
        'approved_by',
        'approved_at',
        'paid_at',
        'transaction_reference',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'commission_rate' => 'decimal:2',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function promoter()
    {
        return $this->belongsTo(AffiliatePromoter::class, 'promoter_id');
    }

    /**
     * Get the source model (polymorphic).
     */
    public function source()
    {
        return $this->morphTo('source', 'source_type', 'source_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }
}
