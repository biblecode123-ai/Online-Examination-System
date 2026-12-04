<?php

namespace App\Http\Controllers\Traits;

use Illuminate\Support\Facades\Cache;

/**
 * Trait CachesResponses
 *
 * Provides caching functionality for frequently accessed API endpoints.
 * Use this trait in controllers to easily cache expensive queries.
 *
 * Usage in controller:
 *   use CachesResponses;
 *
 *   public function index() {
 *       return $this->remember('cache:key', 300, function() {
 *           return Model::with('relation')->get();
 *       });
 *   }
 *
 *   public function update(Request $request, $id) {
 *       $result = $this->performUpdate($request, $id);
 *       $this->invalidateAllCaches(); // Clear caches after data change
 *       return $result;
 *   }
 */
trait CachesResponses
{
    // Cache TTL values in seconds (used as static properties)
    // Access via: self::$ttlShort
    protected static int $ttlShort = 300;       // 5 minutes - for frequently changing data

    protected static int $ttlMedium = 900;       // 15 minutes - for moderately static data

    protected static int $ttlLong = 3600;        // 1 hour - for static data

    protected static int $ttlVeryLong = 7200;    // 2 hours - for highly static data

    /**
     * Remember cache with closure.
     *
     * @return mixed
     */
    protected function remember(string $key, int $ttl, callable $callback)
    {
        return Cache::remember($key, $ttl, $callback);
    }

    /**
     * Remember cache forever (use with caution for rarely changing data).
     *
     * @return mixed
     */
    protected function rememberForever(string $key, callable $callback)
    {
        return Cache::rememberForever($key, $callback);
    }

    /**
     * Forget a cache key.
     */
    protected function forget(string $key): void
    {
        Cache::forget($key);
    }

    /**
     * Generate cache key from request.
     */
    protected function cacheKey(string $prefix, array $params = []): string
    {
        $env = config('app.env', 'production');
        return $env.':'.$prefix.':'.implode(':', $params);
    }

    /**
     * Cache dashboard statistics.
     */
    protected function getCachedDashboardStats(): array
    {
        $env = config('app.env', 'production');
        return $this->remember($env.':dashboard:stats', self::$ttlMedium, function () {
            return [
                'total_users' => \App\Models\User::count(),
                'total_questions' => \App\Models\Question::count(),
                'total_exams' => \App\Models\Exam::count(),
                'total_categories' => \App\Models\ExamCategory::count(),
                'active_students' => \App\Models\User::whereHas('role', function ($q) { $q->where('slug', 'student'); })->count(),
                'active_questions' => \App\Models\Question::where('approved', true)->count(),
                'pending_questions' => \App\Models\Question::where('approved', false)->count(),
                'total_exam_attempts' => \App\Models\ExamAttempt::count(),
                'completed_attempts' => \App\Models\ExamAttempt::where('status', 'completed')->count(),
            ];
        });
    }

    /**
     * Cache exam listing.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    protected function getCachedExams(?int $categoryId = null)
    {
        $env = config('app.env', 'production');
        $key = $this->cacheKey('exams:listing', [
            $categoryId ?? 'all',
        ]);

        return $this->remember($env.':'.$key, self::$ttlMedium, function () use ($categoryId) {
            $query = \App\Models\Exam::with(['category', 'creator']);

            if ($categoryId) {
                $query->where('category_id', $categoryId);
            }


            return $query->orderBy('created_at', 'desc')->paginate(10);
        });
    }

    /**
     * Cache leaderboard.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    protected function getCachedLeaderboard(string $type = 'all_time', int $limit = 100)
    {
        $env = config('app.env', 'production');
        $key = $this->cacheKey('leaderboard:'.$type, ['limit:'.$limit]);

        return $this->remember($env.':'.$key, self::$ttlShort, function () use ($type, $limit) {
            return \App\Models\Leaderboard::with(['student', 'exam'])
                ->where('leaderboard_type', $type)
                ->orderBy('score', 'desc')
                ->orderBy('time_taken', 'asc')
                ->limit($limit)
                ->get();
        });
    }

    /**
     * Invalidate all cached data (call after create/update/delete).
     */
    protected function invalidateAllCaches(): void
    {
        $env = config('app.env', 'production');
        
        // Clear dashboard cache
        $this->forget($env.':dashboard:stats');

        // Clear exam caches
        $this->forget($env.':exams:all');

        // Clear leaderboard caches
        foreach (['daily', 'weekly', 'monthly', 'all_time', 'exam_specific'] as $type) {
            foreach ([10, 50, 100] as $limit) {
                $this->forget($env.":leaderboard:{$type}:limit:{$limit}");
            }
        }
    }
}
