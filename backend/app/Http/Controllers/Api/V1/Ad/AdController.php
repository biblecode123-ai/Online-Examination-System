<?php

namespace App\Http\Controllers\Api\V1\Ad;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\AdResource;
use App\Models\Ad;
use App\Models\AdImpression;
use App\Models\AdMedia;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class AdController extends BaseController
{
    protected $imageService;

    public function __construct(ImageService $imageService)
    {
        $this->imageService = $imageService;
    }

    public function index(): JsonResponse
    {
        $ads = Ad::with(['createdBy', 'media'])->paginate(10);

        return $this->resourceCollectionResponse(AdResource::collection($ads));
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'ad_type' => 'required|in:banner,popup,video,text',
            'media_url' => 'nullable|string',
            'placement' => 'required|in:header,sidebar,footer,content',
            'start_date' => 'required|date',
            'expiration_date' => 'required|date|after:start_date',
            'created_by' => 'required|exists:users,id',
            'is_active' => 'nullable|boolean',
            'slideshow_timer' => 'nullable|integer|min:1000|max:30000',
            'is_slideshow' => 'nullable|boolean',
            'media' => 'nullable|array',
            'media.*' => 'nullable|image|max:10240|mimes:jpg,jpeg,png,gif,webp,svg,mp4,mov,avi,webm',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $adData = $request->except(['media']);
        $ad = Ad::create($adData);

        if ($request->hasFile('media')) {
            $mediaFiles = $request->file('media');
            foreach ($mediaFiles as $index => $file) {
                if ($file instanceof \Illuminate\Http\UploadedFile) {
                    $path = $this->imageService->uploadAdMedia($file, $ad->id);

                    $extension = strtolower($file->getClientOriginalExtension());
                    $mediaType = in_array($extension, ['mp4', 'mov', 'avi', 'webm']) ? 'video' : 'image';

                    AdMedia::create([
                        'ad_id' => $ad->id,
                        'url' => $path,
                        'media_type' => $mediaType,
                        'sort_order' => $index,
                    ]);
                }
            }
        }

        $ad->load(['createdBy', 'media']);

        return $this->createdResponse(new AdResource($ad), 'Ad created successfully');
    }

    public function show($id): JsonResponse
    {
        $ad = Ad::with(['createdBy', 'media'])->findOrFail($id);

        return $this->resourceResponse(new AdResource($ad));
    }

    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|required|string',
            'ad_type' => 'sometimes|required|in:banner,popup,video,text',
            'media_url' => 'nullable|string',
            'placement' => 'sometimes|required|in:header,sidebar,footer,content',
            'start_date' => 'sometimes|required|date',
            'expiration_date' => 'sometimes|required|date|after:start_date',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $ad = Ad::findOrFail($id);
        $ad->update($validator->validated());

        return $this->resourceResponse(new AdResource($ad), 'Ad updated successfully');
    }

    public function destroy($id): JsonResponse
    {
        $ad = Ad::findOrFail($id);
        $ad->delete();

        return $this->noContentResponse('Ad deleted successfully');
    }

    public function getActiveAds($placement): JsonResponse
    {
        $validator = Validator::make(['placement' => $placement], [
            'placement' => 'required|in:header,sidebar,footer,content',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        $ads = Cache::remember("active_ads_{$placement}", 300, function () use ($placement) {
            return Ad::where('placement', $placement)
                ->where('is_active', true)
                ->where('start_date', '<=', now())
                ->where('expiration_date', '>=', now())
                ->with(['createdBy', 'media'])
                ->paginate(10);
        });

        return $this->resourceCollectionResponse(AdResource::collection($ads));
    }

    public function toggleActive($id): JsonResponse
    {
        $ad = Ad::findOrFail($id);
        $ad->is_active = !$ad->is_active;
        $ad->save();

        return $this->resourceResponse(new AdResource($ad), 'Ad status toggled successfully');
    }

    public function statistics(): JsonResponse
    {
        $stats = Cache::remember('ad_statistics', 300, function () {
            $totalAds = Ad::count();
            $activeAds = Ad::where('is_active', true)->count();
            $expiredAds = Ad::where('expiration_date', '<', now())->count();

            $adsByType = Ad::select('ad_type')
                ->selectRaw('COUNT(*) as count')
                ->groupBy('ad_type')
                ->get();

            $adsByPlacement = Ad::select('placement')
                ->selectRaw('COUNT(*) as count')
                ->groupBy('placement')
                ->get();

            return [
                'total_ads' => $totalAds,
                'active_ads' => $activeAds,
                'expired_ads' => $expiredAds,
                'ads_by_type' => $adsByType,
                'ads_by_placement' => $adsByPlacement,
            ];
        });

        return $this->successResponse($stats);
    }

    /**
     * Record an ad impression (view).
     */
    public function recordImpression(Request $request, $id): JsonResponse
    {
        $ad = Ad::findOrFail($id);

        $ipAddress = $request->ip();
        $userId = $request->user()?->id;

        // Check for duplicate impression from same IP/user within 1 hour
        $isUnique = !AdImpression::where('ad_id', $id)
            ->where('impressed_at', '>=', now()->subHour())
            ->where(function ($query) use ($ipAddress, $userId) {
                $query->where('ip_address', $ipAddress);
                if ($userId) {
                    $query->orWhere('user_id', $userId);
                }
            })
            ->exists();

        AdImpression::create([
            'ad_id' => $id,
            'user_id' => $userId,
            'ip_address' => $ipAddress,
            'user_agent' => $request->userAgent(),
            'referrer_url' => $request->header('referer'),
            'placement' => $request->input('placement'),
            'is_unique' => $isUnique,
            'impressed_at' => now(),
        ]);

        return $this->successResponse([
            'impression_recorded' => true,
            'is_unique' => $isUnique,
        ]);
    }
}
