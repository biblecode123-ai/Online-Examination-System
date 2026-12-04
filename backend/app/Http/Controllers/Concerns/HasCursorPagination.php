<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

trait HasCursorPagination
{
    /**
     * Apply hybrid pagination: offset for shallow pages, cursor for deep pages.
     *
     * - If ?cursor= is provided, uses cursor pagination (O(1) per page, ideal for
     *   infinite scroll and deep pagination without performance degradation)
     * - If ?page= is provided and ≤ 20, uses offset pagination (backward compatible
     *   with existing frontend pagination controls)
     * - If ?page= > 20, auto-converts to cursor pagination to avoid the deep-offset
     *   performance penalty that causes 502 gateway timeouts.
     *
     * Cursor paginator response:
     *   meta.next_cursor / meta.prev_cursor  — encoded cursor strings for navigation
     *   meta.path / meta.per_page            — standard paginator fields
     *   links.next / links.prev              — full URLs with cursor params
     *
     * Offset paginator response (pages 1–20):
     *   meta.current_page / meta.last_page / meta.total  — standard paginator fields
     *   links.first / links.last / links.prev / links.next
     *
     * @param  mixed  $query  Eloquent or Query builder instance
     * @param  Request  $request
     * @param  int  $perPage
     * @param  string  $orderColumn  Must be unique for cursor stability (default: created_at)
     * @param  string  $orderDirection
     * @return mixed  LengthAwarePaginator|CursorPaginator
     */
    protected function paginateWithCursor(
        $query,
        Request $request,
        int $perPage,
        string $orderColumn = 'created_at',
        string $orderDirection = 'desc'
    ) {
        // Clamp per_page to prevent excessively large queries that could cause 502 errors
        $perPage = min(max($perPage, 1), 100);

        // Add a safety timeout for slow queries — log a warning if query takes too long
        $startTime = microtime(true);

        $query->orderBy($orderColumn, $orderDirection);

        // Explicit cursor parameter → client is already cursor-aware
        if ($request->has('cursor')) {
            $result = $query->cursorPaginate($perPage, ['*'], 'cursor', $request->cursor); // eager:ok
        } else {
            $page = (int) $request->input('page', 1);

            // Shallow pages → offset pagination (backward compatible)
            if ($page <= 20) {
                $result = $query->paginate($perPage, ['*'], 'page', $page); // eager:ok
            } else {
                // Deep page → auto-switch to cursor pagination
                // Frontend should use meta.next_cursor for subsequent requests
                $result = $query->cursorPaginate($perPage); // eager:ok
            }
        }

        $elapsed = (microtime(true) - $startTime) * 1000;
        if ($elapsed > 1000) {
            Log::warning('Slow paginated query detected', [
                'elapsed_ms' => round($elapsed, 0),
                'per_page' => $perPage,
                'order_column' => $orderColumn,
                'order_direction' => $orderDirection,
                'url' => $request->fullUrl(),
            ]);
        }

        return $result;
    }
}
