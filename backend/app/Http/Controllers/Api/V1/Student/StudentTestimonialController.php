<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\StudentTestimonialResource;
use App\Models\StudentTestimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;

class StudentTestimonialController extends BaseController
{
    /**
     * Display a listing of approved testimonials.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = StudentTestimonial::with(['student:id,name,avatar'])
            ->approved();

        if ($request->has('rating')) {
            $query->byRating($request->rating);
        }

        if ($request->has('course')) {
            $query->byCourse($request->course);
        }

        if ($request->boolean('featured_first', false)) {
            $testimonials = $query->orderBy('is_featured', 'desc')
                ->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 10));
        } else {
            $testimonials = $query->orderBy('created_at', 'desc')
                ->paginate($request->get('per_page', 10));
        }

        return StudentTestimonialResource::collection($testimonials);
    }

    /**
     * Store a newly created testimonial.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'testimonial' => 'required|string|min:10|max:1000',
            'rating' => 'required|integer|min:1|max:5',
            'student_name' => 'nullable|string|max:255',
            'student_avatar' => 'nullable|string|max:255',
            'course_or_exam' => 'nullable|string|max:255',
            'is_anonymous' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $data = $request->all();
        $data['student_id'] = $request->user()->id;

        if (!$request->boolean('is_anonymous') && !$request->has('student_name')) {
            $data['student_name'] = $request->user()->name;
        }

        if (!$request->has('student_avatar')) {
            $data['student_avatar'] = $request->user()->avatar;
        }

        $testimonial = StudentTestimonial::create($data);

        return $this->createdResponse(new StudentTestimonialResource($testimonial));
    }

    /**
     * Display the specified testimonial.
     */
    public function show($id): JsonResponse
    {
        $testimonial = StudentTestimonial::with(['student:id,name,avatar'])
            ->findOrFail($id);

        if (!$testimonial->is_approved) {
            return $this->notFoundResponse('Testimonial not found');
        }

        return $this->successResponse(new StudentTestimonialResource($testimonial));
    }

    /**
     * Update the specified testimonial (admin only).
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'testimonial' => 'sometimes|string|min:10|max:1000',
            'rating' => 'sometimes|integer|min:1|max:5',
            'student_name' => 'nullable|string|max:255',
            'student_avatar' => 'nullable|string|max:255',
            'course_or_exam' => 'nullable|string|max:255',
            'is_approved' => 'boolean',
            'is_featured' => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->update($request->all());

        return $this->successResponse(new StudentTestimonialResource($testimonial));
    }

    /**
     * Remove the specified testimonial (admin only).
     */
    public function destroy($id): JsonResponse
    {
        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->delete();

        return $this->noContentResponse('Testimonial deleted successfully');
    }

    /**
     * Get pending testimonials (admin only).
     */
    public function pending(Request $request): AnonymousResourceCollection
    {
        $testimonials = StudentTestimonial::with(['student:id,name,avatar'])
            ->pending()
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return StudentTestimonialResource::collection($testimonials);
    }

    /**
     * Approve a testimonial (admin only).
     */
    public function approve($id): JsonResponse
    {
        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->approve();

        return $this->successResponse(null, 'Testimonial approved successfully');
    }

    /**
     * Feature a testimonial (admin only).
     */
    public function feature($id): JsonResponse
    {
        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->feature();

        return $this->successResponse(null, 'Testimonial featured successfully');
    }

    /**
     * Unfeature a testimonial (admin only).
     */
    public function unfeature($id): JsonResponse
    {
        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->unfeature();

        return $this->successResponse(null, 'Testimonial unfeatured successfully');
    }

    /**
     * Get featured testimonials.
     */
    public function featured(Request $request): AnonymousResourceCollection
    {
        $testimonials = StudentTestimonial::with(['student:id,name,avatar'])
            ->approved()
            ->featured()
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 10));

        return StudentTestimonialResource::collection($testimonials);
    }

    /**
     * Get testimonials statistics (admin only).
     */
    public function statistics(): JsonResponse
    {
        $total = StudentTestimonial::count();
        $approved = StudentTestimonial::approved()->count();
        $pending = StudentTestimonial::pending()->count();
        $featured = StudentTestimonial::featured()->count();

        $ratingStats = StudentTestimonial::approved()
            ->selectRaw('rating, COUNT(*) as count')
            ->groupBy('rating')
            ->orderBy('rating', 'desc')
            ->paginate(10);

        $averageRating = StudentTestimonial::approved()->avg('rating');

        return $this->successResponse([
            'total_testimonials' => $total,
            'approved_testimonials' => $approved,
            'pending_testimonials' => $pending,
            'featured_testimonials' => $featured,
            'average_rating' => round($averageRating, 2),
            'rating_distribution' => $ratingStats,
        ]);
    }
}
