<?php

namespace App\Http\Controllers;

use App\Helpers\CacheHelper;
use App\Helpers\JobHelper;
use Illuminate\Http\Request;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Bus\Dispatcher;

/**
 * OptimizedController - Base controller with caching and query optimization
 * 
 * Provides methods for:
 * - Optimized pagination with caching
 * - Query optimization with eager loading
 * - Cache invalidation on CRUD operations
 * - Background job dispatching
 * 
 * @package App\Http\Controllers
 */
class OptimizedController extends Controller
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * Default page size for pagination
     */
    const DEFAULT_PAGE_SIZE = 10;

    /**
     * Maximum page size allowed
     */
    const MAX_PAGE_SIZE = 100;

    /**
     * Default cache TTL in minutes
     */
    const DEFAULT_CACHE_TTL = 60;

    /**
     * Get pagination parameters from request
     * 
     * @param Request $request
     * @return array [page, perPage]
     */
    protected function getPaginationParams(Request $request): array
    {
        $page = (int) $request->get('page', 1);
        $perPage = min(
            (int) $request->get('per_page', self::DEFAULT_PAGE_SIZE),
            self::MAX_PAGE_SIZE
        );

        return [$page, $perPage];
    }

    /**
     * Get filters from request
     * 
     * @param Request $request
     * @param array $allowedFilters Allowed filter keys
     * @return array
     */
    protected function getFilters(Request $request, array $allowedFilters = []): array
    {
        $filters = [];
        
        foreach ($allowedFilters as $filter) {
            $value = $request->get($filter);
            if ($value !== null && $value !== '') {
                $filters[$filter] = $value;
            }
        }
        
        return $filters;
    }

    /**
     * Get relationships to eager load
     * 
     * @param Request $request
     * @param array $allowedRelationships Allowed relationship names
     * @return array
     */
    protected function getIncludes(Request $request, array $allowedRelationships = []): array
    {
        $includes = $request->get('include', '');
        
        if (empty($includes)) {
            return [];
        }

        $requestedIncludes = explode(',', $includes);
        $allowed = array_flip($allowedRelationships);
        
        // Only return allowed relationships
        return array_filter($requestedIncludes, fn($include) => isset($allowed[$include]));
    }

    /**
     * Get columns to select
     * 
     * @param Request $request
     * @param array $allowedColumns Allowed column names
     * @param string $default Default column selection
     * @return array
     */
    protected function getColumns(Request $request, array $allowedColumns, string $default = '*'): array
    {
        $fields = $request->get('fields');
        
        if (empty($fields)) {
            return [$default];
        }

        $requestedFields = explode(',', $fields);
        $allowed = array_flip($allowedColumns);
        
        // Only return allowed columns
        $columns = array_filter($requestedFields, fn($field) => isset($allowed[$field]));
        
        return empty($columns) ? [$default] : $columns;
    }

    /**
     * Get sort parameters from request
     * 
     * @param Request $request
     * @param array $allowedSorts Allowed sort fields
     * @return array [column, direction]
     */
    protected function getSortParams(Request $request, array $allowedSorts = []): array
    {
        $sort = $request->get('sort', 'created_at');
        $direction = strtolower($request->get('direction', 'desc'));
        
        // Validate direction
        if (!in_array($direction, ['asc', 'desc'])) {
            $direction = 'desc';
        }
        
        // Validate sort field
        if (!empty($allowedSorts) && !in_array($sort, $allowedSorts)) {
            $sort = 'created_at';
        }
        
        return [$sort, $direction];
    }

    /**
     * Get cached paginated results
     * 
     * @param Request $request
     * @param string $cacheKeyPrefix
     * @param callable $queryCallback
     * @param array $relationships Relationships to eager load
     * @param array $columns Columns to select
     * @param int $ttl Cache TTL in minutes
     * @return LengthAwarePaginator
     */
    protected function getCachedPaginated(
        Request $request,
        string $cacheKeyPrefix,
        callable $queryCallback,
        array $relationships = [],
        array $columns = ['*'],
        int $ttl = self::DEFAULT_CACHE_TTL
    ): LengthAwarePaginator {
        [$page, $perPage] = $this->getPaginationParams($request);
        $filters = $this->getFilters($request);
        
        // Generate cache key
        $cacheKey = CacheHelper::paginatedKey($cacheKeyPrefix, $page, $perPage, $filters);
        
        return CacheHelper::remember($cacheKey, function () use ($queryCallback, $page, $perPage, $relationships, $columns) {
            $query = $queryCallback();
            
            // Apply eager loading to avoid N+1 queries
            if (!empty($relationships)) {
                $query->with($relationships);
            }
            
            // Select only necessary columns to reduce memory usage
            if ($columns !== ['*']) {
                $query->select($columns);
            }
            
            return $query->paginate($perPage, ['*'], 'page', $page);
        }, $ttl);
    }

    /**
     * Get cached single result
     * 
     * @param string $cacheKey
     * @param callable $queryCallback
     * @param array $relationships Relationships to eager load
     * @param array $columns Columns to select
     * @param int $ttl Cache TTL in minutes
     * @return mixed
     */
    protected function getCached(
        string $cacheKey,
        callable $queryCallback,
        array $relationships = [],
        array $columns = ['*'],
        int $ttl = self::DEFAULT_CACHE_TTL
    ) {
        return CacheHelper::remember($cacheKey, function () use ($queryCallback, $relationships, $columns) {
            $query = $queryCallback();
            
            // Apply eager loading
            if (!empty($relationships)) {
                $query->with($relationships);
            }
            
            // Select only necessary columns
            if ($columns !== ['*']) {
                $query->select($columns);
            }
            
            return $query->firstOrFail();
        }, $ttl);
    }

    /**
     * Invalidate cache after create/update/delete
     * 
     * @param string $modelName
     * @param int|null $recordId
     * @return void
     */
    protected function invalidateCache(string $modelName, ?int $recordId = null): void
    {
        CacheHelper::invalidate($modelName, $recordId);
    }

    /**
     * Dispatch a background job
     * 
     * @param mixed $job
     * @param string $queue
     * @param int $delay
     * @return void
     */
    protected function dispatchJob($job, string $queue = 'default', int $delay = 0): void
    {
        JobHelper::dispatch($job, $queue, $delay);
    }

    /**
     * Dispatch an email job
     * 
     * @param mixed $job
     * @param int $delay
     * @return void
     */
    protected function dispatchEmailJob($job, int $delay = 0): void
    {
        JobHelper::dispatchEmail($job, $delay);
    }

    /**
     * Build optimized query with all optimizations
     * 
     * @param Request $request
     * @param callable $baseQuery
     * @param array $allowedRelationships
     * @param array $allowedColumns
     * @param array $allowedFilters
     * @param array $allowedSorts
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function buildOptimizedQuery(
        Request $request,
        callable $baseQuery,
        array $allowedRelationships = [],
        array $allowedColumns = [],
        array $allowedFilters = [],
        array $allowedSorts = []
    ) {
        $query = $baseQuery();
        
        // Eager load relationships (prevents N+1)
        $includes = $this->getIncludes($request, $allowedRelationships);
        if (!empty($includes)) {
            $query->with($includes);
        }
        
        // Select only necessary columns (reduces memory)
        $columns = $this->getColumns($request, $allowedColumns);
        if (!empty($columns) && $columns !== ['*']) {
            $query->select($columns);
        }
        
        // Apply filters
        $filters = $this->getFilters($request, $allowedFilters);
        foreach ($filters as $column => $value) {
            $query->where($column, $value);
        }
        
        // Apply sorting
        [$sort, $direction] = $this->getSortParams($request, $allowedSorts);
        $query->orderBy($sort, $direction);
        
        return $query;
    }

    /**
     * Standard success response
     * 
     * @param mixed $data
     * @param string $message
     * @param int $statusCode
     * @return \Illuminate\Http\JsonResponse
     */
    protected function successResponse($data = null, string $message = 'Success', int $statusCode = 200)
    {
        $response = ['success' => true];
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        $response['message'] = $message;
        
        return response()->json($response, $statusCode);
    }

    /**
     * Standard error response
     * 
     * @param string $message
     * @param int $statusCode
     * @param array $errors
     * @return \Illuminate\Http\JsonResponse
     */
    protected function errorResponse(string $message, int $statusCode = 400, array $errors = [])
    {
        $response = [
            'success' => false,
            'message' => $message
        ];
        
        if (!empty($errors)) {
            $response['errors'] = $errors;
        }
        
        return response()->json($response, $statusCode);
    }
}
