<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class PerformanceMonitor
{
    private float $startTime;

    public function handle(Request $request, Closure $next): Response
    {
        $this->startTime = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $duration = (microtime(true) - $this->startTime) * 1000;

        if ($duration > 500) {
            Log::warning('Slow API request detected (>500ms)', [
                'method' => $request->method(),
                'path' => $request->path(),
                'duration_ms' => round($duration, 2),
                'status' => $response->getStatusCode(),
                'user_id' => $request->user()?->id,
            ]);
        }

        $response->headers->set('X-Response-Time', round($duration, 2) . 'ms');

        return $response;
    }
}
