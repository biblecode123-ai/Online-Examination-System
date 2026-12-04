<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\StudentTestimonialResource;
use App\Models\StudentTestimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Validator;

class FeedbackController extends BaseController
{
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

        $testimonials = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 10));

        return StudentTestimonialResource::collection($testimonials);
    }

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

    public function all(Request $request): AnonymousResourceCollection
    {
        $query = StudentTestimonial::with(['student:id,name,avatar']);

        $testimonials = $query->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return StudentTestimonialResource::collection($testimonials);
    }

    public function show($id): JsonResponse
    {
        $testimonial = StudentTestimonial::with(['student:id,name,avatar'])
            ->findOrFail($id);

        return $this->successResponse(new StudentTestimonialResource($testimonial));
    }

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

    public function approve($id): JsonResponse
    {
        $testimonial = StudentTestimonial::findOrFail($id);
        $testimonial->approve();

        return $this->successResponse(null, 'Feedback approved successfully');
    }

    public function pending(Request $request): AnonymousResourceCollection
    {
        $testimonials = StudentTestimonial::with(['student:id,name,avatar'])
            ->pending()
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 20));

        return StudentTestimonialResource::collection($testimonials);
    }

    public function statistics(): JsonResponse
    {
        $total = StudentTestimonial::count();
        $approved = StudentTestimonial::approved()->count();
        $pending = StudentTestimonial::pending()->count();
        $featured = StudentTestimonial::featured()->count();
        $averageRating = StudentTestimonial::approved()->avg('rating');

        return $this->successResponse([
            'total' => $total,
            'approved' => $approved,
            'pending' => $pending,
            'featured' => $featured,
            'average_rating' => round($averageRating ?? 0, 2),
        ]);
    }
}
