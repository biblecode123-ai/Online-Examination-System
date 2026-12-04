<?php

namespace App\Models\Affiliate;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AffiliatePromoter extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $table = 'affiliate_promoters';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'promoter_code',
        'status',
        'payment_email',
        'payment_phone',
        'payment_method',
        'payment_details',
        'notes',
        'approved_at',
        'suspended_at',
        'approved_by',
        'created_by',
    ];

    protected $casts = [
        'payment_details' => 'array',
        'approved_at' => 'datetime',
        'suspended_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function referralLinks()
    {
        return $this->hasMany(AffiliateReferralLink::class, 'promoter_id');
    }

    public function clicks()
    {
        return $this->hasMany(AffiliateClick::class, 'promoter_id');
    }

    public function visitors()
    {
        return $this->hasMany(AffiliateVisitor::class, 'promoter_id');
    }

    public function attributions()
    {
        return $this->hasMany(AffiliateUserAttribution::class, 'promoter_id');
    }

    public function engagements()
    {
        return $this->hasMany(AffiliateUserEngagement::class, 'promoter_id');
    }

    public function adRevenues()
    {
        return $this->hasMany(AffiliateAdRevenue::class, 'promoter_id');
    }

    public function premiumCommissions()
    {
        return $this->hasMany(AffiliatePremiumCommission::class, 'promoter_id');
    }

    public function commissions()
    {
        return $this->hasMany(AffiliateCommission::class, 'promoter_id');
    }

    public function wallet()
    {
        return $this->hasOne(AffiliateWallet::class, 'promoter_id');
    }

    public function withdrawals()
    {
        return $this->hasMany(AffiliateWithdrawal::class, 'promoter_id');
    }

    public function fraudLogs()
    {
        return $this->hasMany(AffiliateFraudLog::class, 'promoter_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeSuspended($query)
    {
        return $query->where('status', 'suspended');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
