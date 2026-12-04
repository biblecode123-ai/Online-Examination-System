<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateWallet;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AffiliateService
{
    public function __construct(
        protected SettingsService $settings
    ) {}

    /**
     * Get paginated list of promoters with filters.
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        $query = AffiliatePromoter::with(['user', 'wallet', 'approver']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $sortField = $filters['sort_by'] ?? 'created_at';
        $sortDir = $filters['sort_dir'] ?? 'desc';
        $query->orderBy($sortField, $sortDir);

        return $query->paginate($perPage);
    }

    /**
     * Find a promoter by ID.
     */
    public function findById(string $id): AffiliatePromoter
    {
        return AffiliatePromoter::with(['user', 'wallet'])->findOrFail($id);
    }

    /**
     * Find promoter by user ID.
     */
    public function findByUser(int $userId): ?AffiliatePromoter
    {
        return AffiliatePromoter::where('user_id', $userId)->first();
    }

    /**
     * Create a new promoter.
     */
    public function create(array $data, User $createdBy): AffiliatePromoter
    {
        return DB::transaction(function () use ($data, $createdBy) {
            $user = User::findOrFail($data['user_id']);

            $promoter = AffiliatePromoter::create([
                'user_id' => $user->id,
                'promoter_code' => $this->generateUniqueCode(),
                'status' => $data['status'] ?? 'pending',
                'payment_email' => $data['payment_email'] ?? null,
                'payment_phone' => $data['payment_phone'] ?? null,
                'payment_method' => $data['payment_method'] ?? null,
                'payment_details' => $data['payment_details'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $createdBy->id,
            ]);

            // Create wallet for the promoter
            AffiliateWallet::create([
                'promoter_id' => $promoter->id,
            ]);

            return $promoter->load(['user', 'wallet']);
        });
    }

    /**
     * Update a promoter.
     */
    public function update(string $id, array $data): AffiliatePromoter
    {
        $promoter = $this->findById($id);
        $promoter->update($data);

        return $promoter->fresh(['user', 'wallet']);
    }

    /**
     * Activate a promoter.
     */
    public function activate(string $id, User $admin): AffiliatePromoter
    {
        $promoter = $this->findById($id);
        $promoter->update([
            'status' => 'active',
            'approved_at' => now(),
            'approved_by' => $admin->id,
        ]);

        return $promoter->fresh(['user', 'wallet']);
    }

    /**
     * Suspend a promoter.
     */
    public function suspend(string $id): AffiliatePromoter
    {
        $promoter = $this->findById($id);
        $promoter->update([
            'status' => 'suspended',
            'suspended_at' => now(),
        ]);

        return $promoter->fresh(['user', 'wallet']);
    }

    /**
     * Soft delete a promoter.
     */
    public function delete(string $id): bool
    {
        $promoter = $this->findById($id);
        return $promoter->delete();
    }

    /**
     * Restore a soft-deleted promoter.
     */
    public function restore(string $id): AffiliatePromoter
    {
        $promoter = AffiliatePromoter::withTrashed()->findOrFail($id);
        $promoter->restore();

        return $promoter->fresh(['user', 'wallet']);
    }

    /**
     * Generate a unique promoter code.
     */
    protected function generateUniqueCode(): string
    {
        do {
            $code = 'OFJ-' . strtoupper(Str::random(4)) . '-' . random_int(100, 999);
        } while (AffiliatePromoter::where('promoter_code', $code)->exists());

        return $code;
    }
}
