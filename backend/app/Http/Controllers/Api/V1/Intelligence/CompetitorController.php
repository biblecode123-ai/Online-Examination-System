<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Http\Controllers\Controller;
use App\Http\Requests\Intelligence\StoreCompetitorRequest;
use App\Http\Requests\Intelligence\UpdateCompetitorRequest;
use App\Http\Resources\CompetitorResource;
use App\Models\Intelligence\AIInsight;
use App\Models\Intelligence\AppReview;
use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorCategory;
use App\Models\Intelligence\CompetitorContent;
use App\Models\Intelligence\CompetitorFeature;
use App\Models\Intelligence\CompetitorPricing;
use App\Models\Intelligence\CompetitorProduct;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\MarketingCampaign;
use App\Models\Intelligence\IntelligenceAlert;
use App\Services\Intelligence\CompetitorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class CompetitorController extends Controller
{
    public function __construct(
        protected CompetitorService $service
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $competitors = Competitor::orderBy('created_at', 'desc')->paginate($perPage); // eager:ok
        return CompetitorResource::collection($competitors);
    }

    public function show(string $id): CompetitorResource
    {
        return new CompetitorResource($this->service->getById($id));
    }

    public function store(StoreCompetitorRequest $request): CompetitorResource
    {
        return new CompetitorResource($this->service->create($request->validated()));
    }

    public function update(UpdateCompetitorRequest $request, string $id): CompetitorResource
    {
        return new CompetitorResource($this->service->update($id, $request->validated()));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->service->delete($id);
        return response()->json(['message' => 'Competitor deleted successfully.']);
    }

    public function categories(): JsonResponse
    {
        return response()->json(CompetitorCategory::all());
    }

    public function features(string $id): JsonResponse
    {
        return response()->json(CompetitorFeature::where('competitor_id', $id)->get());
    }

    public function allFeatures(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        return response()->json(CompetitorFeature::orderBy('created_at', 'desc')->paginate($perPage)); // eager:ok
    }

    public function pricing(string $id): JsonResponse
    {
        return response()->json(CompetitorPricing::where('competitor_id', $id)->get());
    }

    public function allPricing(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        return response()->json(CompetitorPricing::orderBy('created_at', 'desc')->paginate($perPage)); // eager:ok
    }

    public function products(string $id): JsonResponse
    {
        return response()->json(CompetitorProduct::where('competitor_id', $id)->get());
    }

    public function insights(string $id): JsonResponse
    {
        return response()->json(AIInsight::where('competitor_id', $id)->get());
    }

    public function allInsights(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by', 'created_at'), ['created_at', 'confidence_score']) ? $request->input('sort_by', 'created_at') : 'created_at';
        $sortOrder = $request->input('sort_order', 'desc') === 'asc' ? 'asc' : 'desc';

        $paginated = AIInsight::orderBy($sortBy, $sortOrder)->paginate($perPage)->through(function ($insight) { // eager:ok
            return [
                'id' => $insight->id,
                'competitor_id' => $insight->competitor_id,
                'title' => Str::limit($insight->insight ?? 'AI Insight', 80),
                'content' => $insight->insight ?? '',
                'insight_type' => $insight->category ?? 'General',
                'source' => 'AI Engine',
                'created_at' => $insight->created_at,
            ];
        });

        return response()->json($paginated);
    }

    public function reviews(string $id): JsonResponse
    {
        return response()->json(AppReview::whereHas('app', fn($q) => $q->where('competitor_id', $id))->get());
    }

    public function allReviews(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        return response()->json(AppReview::with('app')->orderBy('created_at', 'desc')->paginate($perPage));
    }

    public function socialAccounts(string $id): JsonResponse
    {
        return response()->json(CompetitorSocialAccount::where('competitor_id', $id)->get());
    }

    public function allSocialAccounts(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by', 'followers'), ['followers', 'created_at', 'username']) ? $request->input('sort_by', 'followers') : 'followers';
        $sortOrder = $request->input('sort_order', 'desc') === 'asc' ? 'asc' : 'desc';

        $paginated = CompetitorSocialAccount::orderBy($sortBy, $sortOrder)->paginate($perPage)->through(function ($account) { // eager:ok
            return [
                'id' => $account->id,
                'competitor_id' => $account->competitor_id,
                'platform' => $account->channel_id ? 'Channel ' . $account->channel_id : 'Social',
                'handle' => $account->username ?? $account->account_name ?? 'Unknown',
                'url' => $account->url ?? '',
                'followers_count' => (int) ($account->followers ?? 0),
                'followers' => (int) ($account->followers ?? 0),
            ];
        });

        return response()->json($paginated);
    }

    public function contentItems(string $id): JsonResponse
    {
        return response()->json(CompetitorContent::where('competitor_id', $id)->get());
    }

    public function allContentItems(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        return response()->json(CompetitorContent::orderBy('created_at', 'desc')->paginate($perPage)); // eager:ok
    }

    public function campaigns(string $id): JsonResponse
    {
        return response()->json(MarketingCampaign::all());
    }

    public function allCampaigns(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        return response()->json(MarketingCampaign::orderBy('created_at', 'desc')->paginate($perPage)); // eager:ok
    }

    public function alerts(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by', 'created_at'), ['created_at', 'severity']) ? $request->input('sort_by', 'created_at') : 'created_at';
        $sortOrder = $request->input('sort_order', 'desc') === 'asc' ? 'asc' : 'desc';

        // Parse filter[severity] — comma-separated, e.g. "high,medium"
        $severityFilter = $request->input('filter.severity');
        $severities = $severityFilter ? array_map('trim', explode(',', $severityFilter)) : [];
        $validSeverities = ['low', 'medium', 'high', 'critical'];
        $severities = array_intersect($severities, $validSeverities);

        $query = IntelligenceAlert::query();

        if (!empty($severities)) {
            $query->whereIn('severity', $severities);
        }

        $unreadCount = (int) IntelligenceAlert::where('is_read', false)->count();

        $paginated = $query->orderBy($sortBy, $sortOrder)->paginate($perPage)->through(function ($alert) { // eager:ok
            return [
                'id' => $alert->id,
                'competitor_id' => null,
                'title' => $alert->message ?? 'Alert',
                'description' => $alert->message ?? '',
                'type' => 'intelligence',
                'severity' => $alert->severity ?? 'medium',
                'is_read' => (bool) ($alert->is_read ?? false),
                'created_at' => $alert->created_at,
            ];
        });

        return response()->json([
            'data' => $paginated->items(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'per_page' => $paginated->perPage(),
            'total' => $paginated->total(),
            'unread_count' => $unreadCount,
        ]);
    }
}
