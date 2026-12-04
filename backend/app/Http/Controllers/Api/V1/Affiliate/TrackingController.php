<?php

namespace App\Http\Controllers\Api\V1\Affiliate;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\V1\Affiliate\TrackClickRequest;
use App\Services\Affiliate\TrackingService;
use Illuminate\Http\JsonResponse;

/**
 * @OA\Tag(
 *     name="Affiliate Tracking",
 *     description="Public endpoints for tracking referral link clicks"
 * )
 */
class TrackingController extends BaseController
{
    public function __construct(
        protected TrackingService $trackingService
    ) {}

    /**
     * Track a referral link click.
     *
     * @OA\Post(
     *     path="/affiliate/track-click",
     *     summary="Track a referral link click",
     *     description="Public endpoint called when a user clicks on an affiliate referral link. No authentication required.",
     *     tags={"Affiliate Tracking"},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"code"},
     *             @OA\Property(property="code", type="string", description="Referral code from the link"),
     *             @OA\Property(property="ip_address", type="string", description="Visitor's IP address"),
     *             @OA\Property(property="user_agent", type="string", description="Browser user agent"),
     *             @OA\Property(property="referrer_url", type="string", description="HTTP referrer"),
     *             @OA\Property(property="landing_page", type="string", description="Landing page URL"),
     *             @OA\Property(property="device_type", type="string", enum={"mobile","tablet","desktop"}),
     *             @OA\Property(property="browser", type="string"),
     *             @OA\Property(property="platform", type="string"),
     *             @OA\Property(property="country", type="string"),
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Click tracked",
     *         @OA\JsonContent(
     *             @OA\Property(property="click_id", type="string", format="uuid"),
     *             @OA\Property(property="promoter_id", type="string", format="uuid"),
     *             @OA\Property(property="redirect_url", type="string", format="url")
     *         )
     *     ),
     *     @OA\Response(
     *         response=422,
     *         description="Validation error"
     *     )
     * )
     */
    public function trackClick(TrackClickRequest $request): JsonResponse
    {
        $click = $this->trackingService->trackClick(
            $request->code,
            $request->validated()
        );

        if (!$click) {
            return $this->successResponse(null, 'Tracked');
        }

        return $this->successResponse([
            'click_id' => $click->id,
            'promoter_id' => $click->promoter_id,
            'redirect_url' => $click->referralLink?->url ?? config('app.url') . '/register',
        ], 'Click tracked');
    }
}
