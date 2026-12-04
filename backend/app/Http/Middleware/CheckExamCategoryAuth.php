<?php

namespace App\Http\Middleware;

use App\Models\Exam;
use App\Models\ExamCategory;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckExamCategoryAuth
{
    protected array $protectedCategories = ['real-exam', 'quiz'];

    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->route('id');
        $slug = $request->route('slug');
        $categoryId = $request->route('categoryId');

        $isProtected = false;

        if ($slug) {
            $isProtected = $this->isProtectedCategory($slug);
        } elseif ($categoryId) {
            $category = ExamCategory::find($categoryId);
            $isProtected = $category && $this->isProtectedCategory($category->slug ?? $category->category_name ?? '');
        } elseif ($id) {
            $category = ExamCategory::find($id);
            if ($category && $this->isProtectedCategory($category->slug ?? $category->category_name ?? '')) {
                $isProtected = true;
            } else {
                $exam = Exam::find($id);
                $isProtected = $exam && $this->isProtectedCategory($exam->category?->slug ?? $exam->category?->category_name ?? '');
            }
        }

        if ($isProtected && ! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated. Please login to access this resource.',
            ], 401);
        }

        return $next($request);
    }

    protected function isProtectedCategory(string $name): bool
    {
        $normalized = strtolower(trim($name));

        return in_array($normalized, $this->protectedCategories);
    }
}
