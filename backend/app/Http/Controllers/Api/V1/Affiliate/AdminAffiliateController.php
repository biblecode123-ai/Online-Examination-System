<?php

namespace App\Http\Controllers\Api\V1\Affiliate;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\V1\Affiliate\ConvertToPromoterRequest;
use App\Http\Requests\V1\Affiliate\StorePromoterRequest;
use App\Http\Requests\V1\Affiliate\UpdatePromoterRequest;
use App\Http\Requests\V1\Affiliate\UpdateSettingRequest;
use App\Http\Resources\V1\Affiliate\AttributionResource;
use App\Http\Resources\V1\Affiliate\CommissionResource;
use App\Http\Resources\V1\Affiliate\FraudLogResource;
use App\Http\Resources\V1\Affiliate\PromoterProfileResource;
use App\Http\Resources\V1\Affiliate\PromoterResource;
use App\Http\Resources\V1\Affiliate\SettingResource;
use App\Http\Resources\V1\Affiliate\WithdrawalResource;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Models\Affiliate\AffiliateWallet;
use App\Models\PromoterProfile;
use App\Models\Role;
use App\Models\User;
use App\Services\Affiliate\AffiliateService;
use App\Services\Affiliate\AnalyticsService;
use App\Services\Affiliate\CommissionService;
use App\Services\Affiliate\FraudDetectionService;
use App\Services\Affiliate\ReferralService;
use App\Services\Affiliate\SettingsService;
use App\Services\Affiliate\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * @OA\Tag(
 *     name="Admin Affiliate",
 *     description="Admin endpoints for managing the affiliate marketing system"
 * )
 */
class AdminAffiliateController extends BaseController
{
    public function __construct(
        protected AffiliateService $affiliateService,
        protected AnalyticsService $analyticsService,
        protected CommissionService $commissionService,
        protected FraudDetectionService $fraudService,
        protected ReferralService $referralService,
        protected SettingsService $settingsService,
        protected WithdrawalService $withdrawalService
    ) {}

    // ========== PROMOTERS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/promoters",
     *     summary="List all affiliate promoters",
     *     description="Get a paginated list of all affiliate promoters",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="per_page", in="query", @OA\Schema(type="integer", default=15)),
     *     @OA\Parameter(name="status", in="query", description="Filter by status", @OA\Schema(type="string", enum={"pending","active","suspended"})),
     *     @OA\Parameter(name="search", in="query", description="Search by referral code or email", @OA\Schema(type="string")),
     *     @OA\Response(response=200, description="Paginated list of promoters"),
     *     @OA\Response(response=403, description="Forbidden")
     * )
     */
    public function promoters(Request $request): JsonResponse
    {
        $promoters = $this->affiliateService->getPaginated($request->all());
        return $this->paginatedResponse($promoters);
    }

    /**
     * @OA\Get(
     *     path="/admin/affiliate/promoters/{id}",
     *     summary="Get promoter details",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter details"),
     *     @OA\Response(response=404, description="Not found")
     * )
     */
    public function showPromoter(string $id): JsonResponse
    {
        $promoter = $this->affiliateService->findById($id);
        $promoter->load(['user', 'wallet', 'referralLinks']);
        return $this->resourceResponse(new PromoterResource($promoter));
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/promoters",
     *     summary="Create a new promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"user_id"},
     *             @OA\Property(property="user_id", type="integer"),
     *             @OA\Property(property="payment_email", type="string", format="email"),
     *             @OA\Property(property="payment_phone", type="string"),
     *             @OA\Property(property="payment_method", type="string", enum={"bank","cbe","telebirr","manual"}),
     *         )
     *     ),
     *     @OA\Response(response=201, description="Promoter created")
     * )
     */
    public function storePromoter(StorePromoterRequest $request): JsonResponse
    {
        $promoter = $this->affiliateService->create(
            $request->validated(),
            $request->user()
        );
        return $this->createdResponse(new PromoterResource($promoter));
    }

    /**
     * @OA\Put(
     *     path="/admin/affiliate/promoters/{id}",
     *     summary="Update promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(@OA\JsonContent(
     *         @OA\Property(property="payment_email", type="string"),
     *         @OA\Property(property="payment_phone", type="string"),
     *         @OA\Property(property="payment_method", type="string"),
     *         @OA\Property(property="payment_details", type="object"),
     *     )),
     *     @OA\Response(response=200, description="Promoter updated")
     * )
     */
    public function updatePromoter(UpdatePromoterRequest $request, string $id): JsonResponse
    {
        $promoter = $this->affiliateService->update($id, $request->validated());
        return $this->successResponse(new PromoterResource($promoter));
    }

    /**
     * Approve a pending promoter application.
     * Activates the promoter and assigns the 'promoter' role to the user.
     *
     * @OA\Post(
     *     path="/admin/affiliate/promoters/{id}/approve-application",
     *     summary="Approve a pending promoter application",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Application approved"),
     *     @OA\Response(response=422, description="Not in pending status")
     * )
     */
    public function approvePromoterApplication(string $id): JsonResponse
    {
        $promoter = $this->affiliateService->findById($id);

        if ($promoter->status !== 'pending') {
            return $this->errorResponse(
                'Only pending applications can be approved. Current status: ' . $promoter->status,
                422
            );
        }

        // Activate the promoter
        $admin = request()->user();
        $this->affiliateService->activate($id, $admin);

        // Assign the 'promoter' role to the user
        $promoterRole = Role::where('slug', 'promoter')->first();
        if ($promoterRole) {
            $promoter->user->update(['role_id' => $promoterRole->id]);
        }

        $promoter->load(['user', 'wallet', 'approver']);

        Log::info('Promoter application approved', [
            'promoter_id' => $promoter->id,
            'user_id' => $promoter->user_id,
            'admin_id' => $admin->id,
        ]);

        return $this->successResponse(
            new PromoterProfileResource($promoter),
            'Promoter application approved successfully.'
        );
    }

    /**
     * Reject a pending promoter application.
     *
     * @OA\Post(
     *     path="/admin/affiliate/promoters/{id}/reject-application",
     *     summary="Reject a pending promoter application",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             @OA\Property(property="reason", type="string", description="Reason for rejection")
     *         )
     *     ),
     *     @OA\Response(response=200, description="Application rejected"),
     *     @OA\Response(response=422, description="Not in pending status")
     * )
     */
    public function rejectPromoterApplication(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => 'nullable|string|max:500']);

        $promoter = $this->affiliateService->findById($id);

        if ($promoter->status !== 'pending') {
            return $this->errorResponse(
                'Only pending applications can be rejected. Current status: ' . $promoter->status,
                422
            );
        }

        $promoter->update([
            'status' => 'rejected',
            'notes' => $request->reason ?? 'Application rejected by admin',
        ]);

        Log::info('Promoter application rejected', [
            'promoter_id' => $promoter->id,
            'user_id' => $promoter->user_id,
            'reason' => $request->reason,
        ]);

        return $this->successResponse(
            new PromoterResource($promoter->fresh(['user'])),
            'Promoter application rejected.'
        );
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/promoters/{id}/activate",
     *     summary="Activate a promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter activated")
     * )
     */
    public function activatePromoter(string $id): JsonResponse
    {
        $promoter = $this->affiliateService->activate($id, request()->user());

        // Assign the 'promoter' role to the user
        $promoterRole = Role::where('slug', 'promoter')->first();
        if ($promoterRole) {
            $promoter->user->update(['role_id' => $promoterRole->id]);
        }

        return $this->successResponse(new PromoterResource($promoter), 'Promoter activated');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/promoters/{id}/suspend",
     *     summary="Suspend a promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter suspended")
     * )
     */
    public function suspendPromoter(string $id): JsonResponse
    {
        $promoter = $this->affiliateService->suspend($id);
        return $this->successResponse(new PromoterResource($promoter), 'Promoter suspended');
    }

    /**
     * @OA\Delete(
     *     path="/admin/affiliate/promoters/{id}",
     *     summary="Soft delete a promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter deleted")
     * )
     */
    public function deletePromoter(string $id): JsonResponse
    {
        $this->affiliateService->delete($id);
        return $this->noContentResponse('Promoter deleted');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/promoters/{id}/restore",
     *     summary="Restore a soft-deleted promoter",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter restored")
     * )
     */
    public function restorePromoter(string $id): JsonResponse
    {
        $promoter = $this->affiliateService->restore($id);
        return $this->successResponse(new PromoterResource($promoter), 'Promoter restored');
    }

    /**
     * Generate a unique promoter code for the RBAC promoter_profiles table.
     */
    protected function generateUniquePromoterCode(): string
    {
        do {
            $code = 'PRM-' . strtoupper(Str::random(4)) . '-' . random_int(100, 999);
        } while (PromoterProfile::where('promoter_code', $code)->exists());

        return $code;
    }

    /**
     * Generate a unique code for the affiliate_promoters table.
     */
    protected function generateUniqueAffiliateCode(): string
    {
        do {
            $code = 'OFJ-' . strtoupper(Str::random(4)) . '-' . random_int(100, 999);
        } while (AffiliatePromoter::where('promoter_code', $code)->exists());

        return $code;
    }

    /**
     * POST /admin/promoters/convert
     *
     * Convert an existing user into a promoter.
     * Assigns the promoter role, creates promoter_profile (RBAC extension),
     * and creates affiliate_promoter record (tracking system).
     */
    public function convertPromoter(ConvertToPromoterRequest $request): JsonResponse
    {
        return DB::transaction(function () use ($request) {
            $user = User::findOrFail($request->user_id);
            $admin = $request->user();

            // Prevent double-conversion
            if ($user->hasRole('promoter')) {
                return $this->errorResponse(
                    'This user is already a promoter.',
                    422
                );
            }

            // 1. Assign promoter role
            $promoterRole = Role::where('slug', 'promoter')->firstOrFail();
            $user->update(['role_id' => $promoterRole->id]);

            // 2. Create the RBAC promoter_profile extension with unique code
            $promoterCode = $request->promoter_code ?? $this->generateUniquePromoterCode();
            $profile = PromoterProfile::create([
                'user_id' => $user->id,
                'promoter_code' => $promoterCode,
                'commission_rate' => $request->commission_rate ?? 10.00,
                'status' => $request->status ?? 'active',
            ]);

            // 3. Create/restore the affiliate system record
            $existingTrashed = AffiliatePromoter::withTrashed()
                ->where('user_id', $user->id)
                ->first();

            if ($existingTrashed && $existingTrashed->trashed()) {
                // Restore and reactivate soft-deleted record
                $existingTrashed->restore();
                $existingTrashed->update([
                    'status' => $profile->status === 'active' ? 'active' : 'pending',
                    'approved_at' => now(),
                    'approved_by' => $admin->id,
                ]);
                $affiliatePromoter = $existingTrashed;
            } elseif (!$existingTrashed) {
                // Create new affiliate promoter record
                $affiliatePromoter = AffiliatePromoter::create([
                    'user_id' => $user->id,
                    'promoter_code' => $this->generateUniqueAffiliateCode(),
                    'status' => $profile->status === 'active' ? 'active' : 'pending',
                    'approved_at' => now(),
                    'approved_by' => $admin->id,
                    'created_by' => $admin->id,
                ]);

                // Create wallet for new affiliate promoter
                AffiliateWallet::create(['promoter_id' => $affiliatePromoter->id]);
            } else {
                // Already exists and active — just use it
                $affiliatePromoter = $existingTrashed;
            }

            Log::info('User converted to promoter', [
                'user_id' => $user->id,
                'admin_id' => $admin->id,
                'promoter_code' => $profile->promoter_code,
                'commission_rate' => $profile->commission_rate,
            ]);

            return $this->createdResponse([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => 'promoter',
                ],
                'promoter_profile' => $profile,
                'affiliate_promoter' => $affiliatePromoter->fresh(['wallet']),
            ]);
        });
    }

    // ========== REFERRAL LINKS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/links",
     *     summary="List all referral links",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="List of referral links")
     * )
     */
    public function referralLinks(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $links = AffiliateReferralLink::with(['promoter.user'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
        return $this->paginatedResponse($links);
    }

    // ========== ATTRIBUTIONS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/attributions",
     *     summary="List user attributions",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Paginated attributions")
     * )
     */
    public function attributions(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $attributions = \App\Models\Affiliate\AffiliateUserAttribution::with(['user', 'promoter.user'])
            ->orderBy('attributed_at', 'desc')
            ->paginate($perPage);
        return $this->paginatedResponse($attributions);
    }

    // ========== COMMISSIONS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/commissions",
     *     summary="List all commissions",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="status", in="query", @OA\Schema(type="string")),
     *     @OA\Parameter(name="type", in="query", @OA\Schema(type="string", enum={"ad","premium","bonus","adjustment"})),
     *     @OA\Response(response=200, description="Paginated commissions")
     * )
     */
    public function commissions(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $query = \App\Models\Affiliate\AffiliateCommission::with(['promoter.user']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        return $this->paginatedResponse($query->orderBy('created_at', 'desc')->paginate($perPage));
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/commissions/{id}/approve",
     *     summary="Approve a commission",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Commission approved")
     * )
     */
    public function approveCommission(string $id): JsonResponse
    {
        $commission = $this->commissionService->approve($id, request()->user()->id);
        return $this->successResponse(new CommissionResource($commission), 'Commission approved');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/commissions/{id}/reject",
     *     summary="Reject a commission",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(@OA\JsonContent(required={"reason"}, @OA\Property(property="reason", type="string"))),
     *     @OA\Response(response=200, description="Commission rejected")
     * )
     */
    public function rejectCommission(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string']);
        $commission = $this->commissionService->reject($id, $request->reason, request()->user()->id);
        return $this->successResponse(new CommissionResource($commission), 'Commission rejected');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/commissions/{id}/mark-paid",
     *     summary="Mark commission as paid",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(@OA\JsonContent(required={"transaction_reference"}, @OA\Property(property="transaction_reference", type="string"))),
     *     @OA\Response(response=200, description="Commission marked as paid")
     * )
     */
    public function markCommissionPaid(Request $request, string $id): JsonResponse
    {
        $request->validate(['transaction_reference' => 'required|string']);
        $commission = $this->commissionService->markAsPaid($id, $request->transaction_reference);
        return $this->successResponse(new CommissionResource($commission), 'Commission marked as paid');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/commissions/bonus",
     *     summary="Create a bonus commission",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"promoter_id","amount","description"},
     *             @OA\Property(property="promoter_id", type="string", format="uuid"),
     *             @OA\Property(property="amount", type="number", format="float"),
     *             @OA\Property(property="description", type="string")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Bonus commission created")
     * )
     */
    public function createBonusCommission(Request $request): JsonResponse
    {
        $request->validate([
            'promoter_id' => 'required|string|exists:affiliate_promoters,id',
            'amount' => 'required|numeric|min:0.01',
            'description' => 'required|string|max:500',
        ]);

        $commission = $this->commissionService->createBonus(
            $request->promoter_id,
            $request->amount,
            $request->description,
            $request->user()->id
        );
        return $this->createdResponse(new CommissionResource($commission));
    }

    // ========== WITHDRAWALS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/withdrawals",
     *     summary="List withdrawals",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Paginated withdrawals")
     * )
     */
    public function withdrawals(Request $request): JsonResponse
    {
        $withdrawals = $this->withdrawalService->getAll($request->all());
        return $this->paginatedResponse($withdrawals);
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/withdrawals/{id}/approve",
     *     summary="Approve a withdrawal request",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Withdrawal approved")
     * )
     */
    public function approveWithdrawal(string $id): JsonResponse
    {
        $withdrawal = $this->withdrawalService->approve($id, request()->user()->id);
        return $this->successResponse(new WithdrawalResource($withdrawal), 'Withdrawal approved');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/withdrawals/{id}/mark-paid",
     *     summary="Mark withdrawal as paid",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(@OA\JsonContent(required={"transaction_reference"}, @OA\Property(property="transaction_reference", type="string"))),
     *     @OA\Response(response=200, description="Withdrawal marked as paid")
     * )
     */
    public function markWithdrawalPaid(Request $request, string $id): JsonResponse
    {
        $withdrawal = $this->withdrawalService->markAsPaid($id, $request->transaction_reference);
        return $this->successResponse(new WithdrawalResource($withdrawal), 'Withdrawal marked as paid');
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/withdrawals/{id}/reject",
     *     summary="Reject a withdrawal request",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(@OA\JsonContent(required={"reason"}, @OA\Property(property="reason", type="string"))),
     *     @OA\Response(response=200, description="Withdrawal rejected")
     * )
     */
    public function rejectWithdrawal(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => 'required|string']);
        $withdrawal = $this->withdrawalService->reject($id, $request->reason, request()->user()->id);
        return $this->successResponse(new WithdrawalResource($withdrawal), 'Withdrawal rejected');
    }

    // ========== FRAUD LOGS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/fraud-logs",
     *     summary="List fraud detection logs",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="status", in="query", @OA\Schema(type="string", enum={"open","resolved","false_positive"})),
     *     @OA\Parameter(name="severity", in="query", @OA\Schema(type="string", enum={"low","medium","high","critical"})),
     *     @OA\Response(response=200, description="Paginated fraud logs")
     * )
     */
    public function fraudLogs(Request $request): JsonResponse
    {
        $perPage = $request->input('per_page', 15);
        $query = \App\Models\Affiliate\AffiliateFraudLog::with(['promoter.user']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('severity')) {
            $query->where('severity', $request->severity);
        }

        return $this->paginatedResponse($query->orderBy('created_at', 'desc')->paginate($perPage));
    }

    /**
     * @OA\Post(
     *     path="/admin/affiliate/fraud-logs/{id}/resolve",
     *     summary="Resolve a fraud log",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"resolution_notes","status"},
     *             @OA\Property(property="resolution_notes", type="string"),
     *             @OA\Property(property="status", type="string", enum={"resolved","false_positive"})
     *         )
     *     ),
     *     @OA\Response(response=200, description="Fraud log resolved")
     * )
     */
    public function resolveFraudLog(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'resolution_notes' => 'required|string',
            'status' => 'required|in:resolved,false_positive',
        ]);

        $log = \App\Models\Affiliate\AffiliateFraudLog::findOrFail($id);
        $log->update([
            'status' => $request->status,
            'resolution_notes' => $request->resolution_notes,
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        return $this->successResponse(new FraudLogResource($log), 'Fraud log resolved');
    }

    // ========== SETTINGS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/settings",
     *     summary="Get all affiliate settings",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="List of settings")
     * )
     */
    public function settings(): JsonResponse
    {
        $settings = Cache::remember('affiliate_settings_list', 300, function () {
            return \App\Models\Affiliate\AffiliateSetting::active()->get();
        });
        return $this->resourceCollectionResponse(SettingResource::collection($settings));
    }

    /**
     * @OA\Put(
     *     path="/admin/affiliate/settings/{key}",
     *     summary="Update an affiliate setting",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="key", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"value"},
     *             @OA\Property(property="value", type="string"),
     *             @OA\Property(property="type", type="string", enum={"string","integer","float","boolean","json"})
     *         )
     *     ),
     *     @OA\Response(response=200, description="Setting updated")
     * )
     */
    public function updateSetting(UpdateSettingRequest $request, string $key): JsonResponse
    {
        $setting = $this->settingsService->set(
            $key,
            $request->value,
            $request->type
        );
        Cache::forget('affiliate_settings_list');
        return $this->successResponse(new SettingResource($setting), 'Setting updated');
    }

    // ========== ANALYTICS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/analytics",
     *     summary="Get affiliate analytics overview",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Analytics overview")
     * )
     */
    public function analytics(): JsonResponse
    {
        $overview = $this->analyticsService->adminOverview();
        return $this->successResponse($overview);
    }

    // ========== REPORTS ==========

    /**
     * @OA\Get(
     *     path="/admin/affiliate/promoters/{id}/report",
     *     summary="Get detailed promoter report",
     *     tags={"Admin Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="string", format="uuid")),
     *     @OA\Response(response=200, description="Promoter performance report")
     * )
     */
    public function promoterReport(string $id): JsonResponse
    {
        $report = $this->analyticsService->promoterDashboard($id);
        return $this->successResponse($report);
    }
}
