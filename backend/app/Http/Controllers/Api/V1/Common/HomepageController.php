<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\HomepageService;
use Illuminate\Http\JsonResponse;

class HomepageController extends BaseController
{
    protected HomepageService $homepageService;

    public function __construct(HomepageService $homepageService)
    {
        $this->homepageService = $homepageService;
    }

    /**
     * Aggregated homepage data (categories, exams, posts, scholarships, testimonials, departments).
     */
    public function index(): JsonResponse
    {
        $bundle = $this->homepageService->getBundle();

        return $this->successResponse($bundle)
            ->header('Cache-Control', 'public, max-age=60, s-maxage=60, stale-while-revalidate=300');
    }
}
