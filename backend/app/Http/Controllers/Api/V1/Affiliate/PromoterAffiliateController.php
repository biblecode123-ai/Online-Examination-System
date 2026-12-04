<?php

namespace App\Http\Controllers\Api\V1\Affiliate;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\V1\Affiliate\StoreReferralLinkRequest;
use App\Http\Requests\V1\Affiliate\StoreWithdrawalRequest;
use App\Http\Resources\V1\Affiliate\CommissionResource;
use App\Http\Resources\V1\Affiliate\PromoterResource;
use App\Http\Resources\V1\Affiliate\ReferralLinkResource;
use App\Http\Resources\V1\Affiliate\WalletResource;
use App\Http\Resources\V1\Affiliate\WithdrawalResource;
use App\Services\Affiliate\AffiliateService;
use App\Services\Affiliate\AnalyticsService;
use App\Services\Affiliate\AttributionService;
use App\Services\Affiliate\CommissionService;
use App\Services\Affiliate\ReferralService;
use App\Services\Affiliate\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @OA\Tag(
 *     name="Promoter Affiliate",
 *     description="Promoter-facing endpoints for managing their affiliate account"
 * )
 */
class PromoterAffiliateController extends BaseController
{
    public function __construct(
        protected AffiliateService $affiliateService,
        protected AnalyticsService $analyticsService,
        protected AttributionService $attributionService,
        protected CommissionService $commissionService,
        protected ReferralService $referralService,
        protected WithdrawalService $withdrawalService
    ) {}

    /**
     * Get the promoter for the authenticated user.
     */
    protected function getPromoter(): \App\Models\Affiliate\AffiliatePromoter
    {
        $promoter = $this->affiliateService->findByUser(auth()->id());
        if (!$promoter) {
            abort(404, 'You are not registered as an affiliate promoter');
        }
        return $promoter;
    }

    // ========== DASHBOARD ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/dashboard",
     *     summary="Get promoter dashboard",
     *     description="Returns dashboard metrics including earnings, clicks, referrals, and commission summary",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Dashboard data",
     *         @OA\JsonContent(
     *             @OA\Property(property="metrics", type="object"),
     *             @OA\Property(property="recent_commissions", type="array", @OA\Items(ref="#/components/schemas/Commission")),
     *             @OA\Property(property="wallet", ref="#/components/schemas/Wallet")
     *         )
     *     ),
     *     @OA\Response(response=404, description="Not an affiliate promoter")
     * )
     */
    public function dashboard(): JsonResponse
    {
        $promoter = $this->getPromoter();
        $report = $this->analyticsService->promoterDashboard($promoter->id);
        return $this->successResponse($report);
    }

    // ========== PROFILE ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/profile",
     *     summary="Get promoter profile",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Promoter profile",
     *         @OA\JsonContent(ref="#/components/schemas/Promoter")
     *     )
     * )
     */
    public function profile(): JsonResponse
    {
        $promoter = $this->getPromoter();
        $promoter->load(['user', 'wallet']);
        return $this->resourceResponse(new PromoterResource($promoter));
    }

    /**
     * @OA\Put(
     *     path="/promoter/affiliate/profile",
     *     summary="Update promoter profile",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="payment_email", type="string", format="email"),
     *             @OA\Property(property="payment_phone", type="string"),
     *             @OA\Property(property="payment_method", type="string", enum={"bank","cbe","telebirr","manual"}),
     *             @OA\Property(property="payment_details", type="object")
     *         )
     *     ),
     *     @OA\Response(response=200, description="Profile updated")
     * )
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $validated = $request->validate([
            'payment_email' => 'nullable|email|max:255',
            'payment_phone' => 'nullable|string|max:20',
            'payment_method' => 'nullable|in:bank,cbe,telebirr,manual',
            'payment_details' => 'nullable|array',
        ]);

        $promoter->update($validated);
        return $this->successResponse(new PromoterResource($promoter->fresh(['user', 'wallet'])));
    }

    // ========== REFERRAL LINKS ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/links",
     *     summary="List referral links",
     *     description="Get all referral links for the authenticated promoter",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Paginated referral links",
     *         @OA\JsonContent(type="array", @OA\Items(ref="#/components/schemas/ReferralLink"))
     *     )
     * )
     */
    public function referralLinks(Request $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $links = $this->referralService->getByPromoter($promoter->id, $request->all());
        return $this->paginatedResponse($links);
    }

    /**
     * @OA\Post(
     *     path="/promoter/affiliate/links",
     *     summary="Create a new referral link",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         @OA\JsonContent(
     *             @OA\Property(property="campaign", type="string"),
     *             @OA\Property(property="utm_source", type="string"),
     *             @OA\Property(property="utm_medium", type="string"),
     *             @OA\Property(property="utm_campaign", type="string"),
     *             @OA\Property(property="utm_term", type="string"),
     *             @OA\Property(property="utm_content", type="string")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Referral link created")
     * )
     */
    public function storeReferralLink(StoreReferralLinkRequest $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $link = $this->referralService->create($promoter->id, $request->validated());
        return $this->createdResponse(new ReferralLinkResource($link));
    }

    // ========== COMMISSIONS ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/commissions",
     *     summary="List commissions",
     *     description="Get paginated commission history for the authenticated promoter",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="status", in="query", @OA\Schema(type="string", enum={"pending","approved","rejected","paid"})),
     *     @OA\Parameter(name="type", in="query", @OA\Schema(type="string", enum={"ad","premium","bonus","adjustment"})),
     *     @OA\Response(response=200, description="Paginated commissions")
     * )
     */
    public function commissions(Request $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $commissions = $this->commissionService->getByPromoter($promoter->id, $request->all());
        return $this->paginatedResponse($commissions);
    }

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/commissions/summary",
     *     summary="Get commission summary",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Commission summary metrics")
     * )
     */
    public function commissionSummary(): JsonResponse
    {
        $promoter = $this->getPromoter();
        $report = $this->analyticsService->promoterDashboard($promoter->id);
        return $this->successResponse($report['metrics'] ?? []);
    }

    // ========== WALLET ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/wallet",
     *     summary="Get wallet details",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Wallet with balances",
     *         @OA\JsonContent(ref="#/components/schemas/Wallet")
     *     )
     * )
     */
    public function wallet(): JsonResponse
    {
        $promoter = $this->getPromoter();
        $promoter->load('wallet');
        return $this->resourceResponse(new WalletResource($promoter->wallet));
    }

    // ========== WITHDRAWALS ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/withdrawals",
     *     summary="List withdrawals",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Paginated withdrawals")
     * )
     */
    public function withdrawals(Request $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $withdrawals = $this->withdrawalService->getByPromoter($promoter->id, $request->all());
        return $this->paginatedResponse($withdrawals);
    }

    /**
     * @OA\Post(
     *     path="/promoter/affiliate/withdrawals",
     *     summary="Request a withdrawal",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"amount","payment_method"},
     *             @OA\Property(property="amount", type="number", format="float"),
     *             @OA\Property(property="payment_method", type="string", enum={"bank","cbe","telebirr","manual"}),
     *             @OA\Property(property="payment_phone", type="string"),
     *             @OA\Property(property="payment_details", type="object")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Withdrawal requested"),
     *     @OA\Response(response=422, description="Insufficient balance or below minimum")
     * )
     */
    public function requestWithdrawal(StoreWithdrawalRequest $request): JsonResponse
    {
        $promoter = $this->getPromoter();

        try {
            $withdrawal = $this->withdrawalService->request(
                $promoter->id,
                $request->validated()
            );
            return $this->createdResponse(new WithdrawalResource($withdrawal));
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 422);
        }
    }

    // ========== REFERRALS ==========

    /**
     * @OA\Get(
     *     path="/promoter/affiliate/referrals",
     *     summary="List referred users",
     *     description="Get paginated list of users who registered through the promoter's referral links",
     *     tags={"Promoter Affiliate"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(response=200, description="Paginated user attributions")
     * )
     */
    public function myReferrals(Request $request): JsonResponse
    {
        $promoter = $this->getPromoter();
        $users = $this->attributionService->getUsersForPromoter($promoter->id, $request->all());
        return $this->paginatedResponse($users);
    }
}
