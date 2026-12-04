<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\University;
use App\Models\UniversityReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversityReviewController extends BaseController
{
    public function index(Request $request, string $id)
    {
        try {
            $university = $this->findUniversity($id);

            if (!$university) {
                \Log::warning("Review index failed: university id={$id} not found.");
                return $this->errorResponse('University not found', 404);
            }

            // Verify table existence safely
            if (!\Schema::hasTable('university_reviews')) {
                \Log::error("Table university_reviews is missing on production!");
                return response()->json([
                    'success' => true,
                    'data' => ['reviews' => [], 'avg_rating' => 0, 'total_reviews' => 0],
                ]);
            }

            $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

            $reviews = $university->reviews()
                ->with('user:id,name')
                ->latest()
                ->paginate($perPage);

            $avgRating = $university->reviews()->avg('rating');
            $totalReviews = $university->reviews()->count();

            // Rating distribution keyed by star count (1..5).
            $distribution = array_fill(1, 5, 0);
            foreach ($university->reviews()->selectRaw('rating, COUNT(*) as cnt')->groupBy('rating')->get() as $row) {
                $distribution[(int) $row->rating] = (int) $row->cnt;
            }

            return response()->json([
                'success' => true,
                'message' => 'Success',
                'data' => [
                    'reviews' => $reviews->items(),
                    // null (not 0) when there are no reviews — the frontend
                    // must distinguish "no rating" from a verified zero.
                    'avg_rating' => $totalReviews > 0 ? round((float) $avgRating, 1) : null,
                    'total_reviews' => $totalReviews,
                    'rating_distribution' => $distribution,
                ],
                'meta' => [
                    'pagination' => [
                        'current_page' => $reviews->currentPage(),
                        'per_page' => $reviews->perPage(),
                        'total' => $reviews->total(),
                        'total_pages' => $reviews->lastPage(),
                    ],
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error("CRITICAL ERROR in Review index for university id={$id}: " . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json(['success' => false, 'message' => 'Internal Server Error: ' . $e->getMessage()], 500);
        }
    }

    public function store(Request $request, string $id)
    {
        $university = $this->findUniversity($id);

        if (!$university) {
            \Log::warning("Review store failed: university id={$id} not found.");
            return $this->errorResponse('University not found', 404);
        }

        try {
            $validated = $request->validate([
                'rating' => 'required|integer|min:1|max:5',
                'title' => 'nullable|string|max:255',
                'review' => 'nullable|string|max:5000',
            ]);

            $review = UniversityReview::updateOrCreate(
                ['user_id' => $request->user()->id, 'university_id' => $university->id],
                [
                    'rating' => $validated['rating'],
                    'title' => $validated['title'] ?? null,
                    'review' => $validated['review'] ?? null,
                ],
            );

            return $this->successResponse(
                $review->load('user:id,name'),
                'Review submitted successfully'
            );
        } catch (\Throwable $e) {
            \Log::error("Review store failed for university id={$id}: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return $this->serverErrorResponse('Failed to submit review', 500);
        }
    }

    public function destroy(Request $request, int $reviewId)
    {
        $review = UniversityReview::find($reviewId);

        if (!$review) {
            return $this->errorResponse('Review not found', 404);
        }

        if ($review->user_id !== $request->user()->id) {
            return $this->errorResponse('You are not authorized to delete this review', 403);
        }

        $review->delete();

        return $this->successResponse(null, 'Review deleted successfully');
    }

    public function update(Request $request, string $id, int $reviewId)
    {
        $review = UniversityReview::find($reviewId);

        if (!$review) {
            return $this->errorResponse('Review not found', 404);
        }

        if ($review->user_id !== $request->user()->id) {
            return $this->errorResponse('You are not authorized to update this review', 403);
        }

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:255',
            'review' => 'nullable|string|max:5000',
        ]);

        $review->update([
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'review' => $validated['review'] ?? null,
        ]);

        return $this->successResponse(
            $review->load('user:id,name'),
            'Review updated successfully'
        );
    }

    public function markHelpful(Request $request, string $id, int $reviewId)
    {
        $review = UniversityReview::find($reviewId);

        if (!$review) {
            return $this->errorResponse('Review not found', 404);
        }

        $userId = $request->user()->id;

        // Pivot may be absent on older deployments — degrade to a plain
        // increment so the feature still works.
        if (!\Schema::hasTable('university_review_helpful')) {
            $review->increment('helpful_count');
            return $this->successResponse(['helpful_count' => (int) $review->fresh()->helpful_count], 'Review marked as helpful');
        }

        // Atomic, idempotent per-user like: insert-or-ignore then count.
        $inserted = \DB::table('university_review_helpful')->insertOrIgnore([
            'review_id' => $reviewId,
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted > 0) {
            $review->increment('helpful_count');
        }

        return $this->successResponse(['helpful_count' => (int) $review->fresh()->helpful_count], 'Review marked as helpful');
    }

    private function findUniversity(string $identifier)
    {
        $query = University::query();

        if (\Illuminate\Support\Facades\Schema::hasColumn('universities', 'slug')) {
            return $query->where('slug', $identifier)
                ->orWhere('id', $identifier)
                ->first();
        }

        return $query->where('id', $identifier)->first();
    }
}
