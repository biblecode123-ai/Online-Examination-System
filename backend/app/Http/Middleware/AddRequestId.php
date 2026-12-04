<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * AddRequestId Middleware
 *
 * Adds a unique request ID to every API request for tracing and correlation.
 * The request ID is:
 * - Added to the response header (X-Request-Id)
 * - Set in Log context for structured logging correlation
 * - Passed to the request attributes for downstream use
 */
class AddRequestId
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Use existing request ID if provided by client (for distributed tracing)
        $requestId = $request->header('X-Request-Id');

        if (!$requestId) {
            $requestId = (string) Str::uuid();
        }

        // Store in request attributes for downstream use
        $request->attributes->set('request_id', $requestId);

        // Set in log context for the duration of this request
        Log::withContext([
            'request_id' => $requestId,
        ]);

        $response = $next($request);

        // Add request ID to response headers
        $response->headers->set('X-Request-Id', $requestId);

        return $response;
    }
}
