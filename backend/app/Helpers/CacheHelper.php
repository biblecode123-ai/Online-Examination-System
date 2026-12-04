<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;

/**
 * CacheHelper - Reusable caching operations for the application
 *
 * Provides methods for caching with automatic tag-based invalidation
 * and consistent cache key generation.
 */
class CacheHelper
{
    /**
     * Default cache TTL in minutes
     */
    const DEFAULT_TTL = 60;

    /**
     * Get a cached value or execute callback and cache result
     *
     * @param  string  $key Unique cache key
     * @param  callable  $callback Function to execute if cache miss
     * @param  int  $ttl Time to live in minutes
     * @return mixed
     */
    public static function remember(string $key, callable $callback, int $ttl = self::DEFAULT_TTL)
    {
        return Cache::remember($key, now()->addMinutes($ttl), $callback);
    }

    /**
     * Get a cached value or execute callback and cache result forever
     *
     * @param  string  $key Unique cache key
     * @param  callable  $callback Function to execute if cache miss
     * @return mixed
     */
    public static function rememberForever(string $key, callable $callback)
    {
        return Cache::rememberForever($key, $callback);
    }

    /**
     * Generate a consistent cache key from parameters
     *
     * @param  string  $prefix Key prefix (e.g., 'exams', 'users')
     * @param  array  $params Parameters to include in key
     */
    public static function generateKey(string $prefix, array $params = []): string
    {
        $key = $prefix;

        if (! empty($params)) {
            // Sort keys for consistent key generation
            ksort($params);
            $key .= ':'.implode(':', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($params), array_values($params)));
        }

        return $key;
    }

    /**
     * Generate paginated cache key
     *
     * @param  string  $prefix Key prefix
     * @param  int  $page Page number
     * @param  int  $perPage Items per page
     * @param  array  $filters Additional filters
     */
    public static function paginatedKey(string $prefix, int $page = 1, int $perPage = 10, array $filters = []): string
    {
        return self::generateKey($prefix, array_merge([
            'page' => $page,
            'per_page' => $perPage,
        ], $filters));
    }

    /**
     * Clear cache by prefix pattern
     * Note: Only works with Redis cache driver
     *
     * @param  string  $prefix Cache key prefix to clear
     */
    public static function clearByPrefix(string $prefix): bool
    {
        $driver = config('cache.default');

        if ($driver === 'redis') {
            $redis = Cache::getStore()->getRedis();
            $prefix = config('cache.prefix', 'laravel_cache').$prefix;

            // Get all keys matching prefix and delete them
            $keys = $redis->keys($prefix.'*');
            if (! empty($keys)) {
                $redis->del($keys);
            }

            return true;
        }

        // For file/cache drivers, clear entire cache
        Cache::flush();

        return true;
    }

    /**
     * Clear cache for specific model type
     *
     * @param  string  $model Model name (e.g., 'Exam', 'User')
     */
    public static function clearModelCache(string $model): bool
    {
        return self::clearByPrefix($model);
    }

    /**
     * Invalidate related caches when a record is created/updated/deleted
     *
     * @param  string  $model Model name
     * @param  int|null  $id Record ID (optional, if null clears all)
     */
    public static function invalidate(string $model, ?int $id = null): bool
    {
        // Clear list caches
        self::clearModelCache($model);

        // Clear paginated caches
        self::clearByPrefix("{$model}:page");

        // If specific ID provided, clear detail cache
        if ($id !== null) {
            Cache::forget("{$model}:{$id}");
        }

        return true;
    }

    /**
     * Cache a database query result
     *
     * @param  string  $key Cache key
     * @param  \Closure  $query Query closure returning Builder
     * @param  int  $ttl Time to live in minutes
     * @param  array  $relations Relationships to eager load
     * @param  array  $columns Columns to select
     * @return mixed
     */
    public static function cacheQuery(string $key, \Closure $query, int $ttl = self::DEFAULT_TTL, array $relations = [], array $columns = ['*'])
    {
        return self::remember($key, function () use ($query, $relations, $columns) {
            $query = $query();

            // Apply eager loading if relations specified
            if (! empty($relations)) {
                $query->with($relations);
            }

            // Select specific columns if specified
            if ($columns !== ['*']) {
                $query->select($columns);
            }

            return $query->get();
        }, $ttl);
    }

    /**
     * Get cached count or execute count query
     *
     * @param  string  $key Cache key
     * @param  \Closure  $query Query closure returning Builder
     * @param  int  $ttl Time to live in minutes
     */
    public static function cacheCount(string $key, \Closure $query, int $ttl = self::DEFAULT_TTL): int
    {
        return self::remember($key, function () use ($query) {
            return $query()->count();
        }, $ttl);
    }
}
