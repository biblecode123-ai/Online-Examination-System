<?php

namespace App\Http\Controllers\Api\V1\Affiliate;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\V1\Affiliate\PromoterApplicationRequest;
use App\Http\Resources\V1\Affiliate\PromoterProfileResource;
use App\Services\Affiliate\AffiliateService;
use App\Services\Affiliate\SettingsService;
use Illuminate\Http\JsonResponse;

/**
 * @OA\Tag(
 *     name="Promoter Registration",
 *     description="Endpoints for users to apply, check status, and withdraw promoter applications"
 * )
 */
class PromoterRegistrationController extends BaseController
{
    public function __construct(
        protected AffiliateService $affiliateService,
        protected SettingsService $settingsService
    ) {}

    /**
     * Submit an application to become an affiliate promoter.
     *
     * Creates a promoter record with 'pending' status.
     * An admin must approve the application before the promoter is active.
     *
     * @OA\Post(
     *     path="/affiliate/apply",
     *     summary="Submit promoter application",
     *     description="Submit an application to become an affiliate promoter. Creates a promoter record with 'pending' status. An admin must approve before activation.",
     *     tags={"Promoter Registration"},
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(ref="#/components/schemas/PromoterApplyRequest")
     *     ),
     *     @OA\Response(
     *         response=201,
     *         description="Application submitted successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Your promoter application has been submitted successfully and is pending review."),
     *             @OA\Property(property="data", ref="#/components/schemas/PromoterProfile")
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthenticated",
     *         @OA\JsonContent(ref="#/components/schemas/UnauthorizedResponse")
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error or already applied",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=false),
     *             @OA\Property(property="message", type="string", example="Your promoter application is already pending review.")
     *         )
     *     )
     * )
     */
    public function apply(PromoterApplicationRequest $request): JsonResponse
    {
        $user = $request->user();

        // Check if user already has a promoter record
        $existing = $this->affiliateService->findByUser($user->id);
        if ($existing) {
            return $this->errorResponse(
                match ($existing->status) {
                    'pending' => 'Your promoter application is already pending review.',
                    'active' => 'You are already registered as an affiliate promoter.',
                    'suspended' => 'Your promoter account has been suspended. Please contact support.',
                    default => 'You already have a promoter account.',
                },
                422
            );
        }

        $promoter = $this->affiliateService->create(
            [
                'user_id' => $user->id,
                'status' => 'pending',
                'payment_email' => $request->payment_email,
                'payment_phone' => $request->payment_phone,
                'payment_method' => $request->payment_method,
                'payment_details' => $request->payment_details,
                'notes' => $request->notes,
            ],
            $user
        );

        $promoter->load(['user', 'wallet']);

        // Log the application
        \Log::info('New promoter application submitted', [
            'user_id' => $user->id,
            'promoter_id' => $promoter->id,
            'promoter_code' => $promoter->promoter_code,
        ]);

        return $this->createdResponse(
            new PromoterProfileResource($promoter),
            'Your promoter application has been submitted successfully and is pending review.'
        );
    }

    /**
     * Check the status of the authenticated user's promoter application.
     *
     * @OA\Get(
     *     path="/affiliate/application-status",
     *     summary="Check promoter application status",
     *     description="Check whether the authenticated user has applied to become a promoter and what the current status is.",
     *     tags={"Promoter Registration"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Application status retrieved",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="data", ref="#/components/schemas/ApplicationStatusResponse")
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthenticated",
     *         @OA\JsonContent(ref="#/components/schemas/UnauthorizedResponse")
     *     )
     * )
     */
    public function applicationStatus(): JsonResponse
    {
        $user = request()->user();
        $promoter = $this->affiliateService->findByUser($user->id);

        if (!$promoter) {
            return $this->successResponse([
                'status' => 'not_applied',
                'can_apply' => true,
                'message' => 'You have not applied to become a promoter yet.',
            ]);
        }

        $promoter->load(['user', 'wallet']);

        return $this->successResponse([
            'status' => $promoter->status,
            'can_apply' => false,
            'promoter' => new PromoterProfileResource($promoter),
            'message' => match ($promoter->status) {
                'pending' => 'Your application is being reviewed by the admin team.',
                'active' => 'Your promoter account is active. Start sharing your referral links!',
                'suspended' => 'Your promoter account has been suspended.',
                'rejected' => 'Your promoter application was not approved. Please contact support for more information.',
                default => 'Your promoter application status: ' . $promoter->status,
            },
        ]);
    }

    /**
     * Withdraw a pending promoter application.
     *
     * @OA\Post(
     *     path="/affiliate/withdraw-application",
     *     summary="Withdraw promoter application",
     *     description="Withdraw a pending promoter application. Only works if the application is in 'pending' status. The promoter record will be soft-deleted.",
     *     tags={"Promoter Registration"},
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Application withdrawn",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="message", type="string", example="Your promoter application has been withdrawn."),
     *             @OA\Property(property="data", type="null")
     *         )
     *     ),
     *     @OA\Response(
     *         response=401,
     *         description="Unauthenticated",
     *         @OA\JsonContent(ref="#/components/schemas/UnauthorizedResponse")
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="No application found",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=false),
     *             @OA\Property(property="message", type="string", example="You do not have a pending promoter application.")
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Application not in pending status",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=false),
     *             @OA\Property(property="message", type="string", example="Only pending applications can be withdrawn. Current status: active")
     *         )
     *     )
     * )
     */
    public function withdrawApplication(): JsonResponse
    {
        $user = request()->user();
        $promoter = $this->affiliateService->findByUser($user->id);

        if (!$promoter) {
            return $this->errorResponse('You do not have a pending promoter application.', 404);
        }

        if ($promoter->status !== 'pending') {
            return $this->errorResponse(
                'Only pending applications can be withdrawn. Current status: ' . $promoter->status,
                422
            );
        }

        $promoter->delete();

        \Log::info('Promoter application withdrawn', [
            'user_id' => $user->id,
            'promoter_id' => $promoter->id,
        ]);

        return $this->successResponse(null, 'Your promoter application has been withdrawn.');
    }
}
