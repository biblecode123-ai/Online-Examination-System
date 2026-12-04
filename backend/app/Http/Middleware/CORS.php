<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CORS
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->is('api/*')) {
            $origin = $request->header('Origin');
            if ($origin) {
                $allowed = config('cors.allowed_origins', []);
                $patterns = config('cors.allowed_origins_patterns', []);
                $allowedWildcard = in_array('*', $allowed);

                $isAllowed = $allowedWildcard || in_array($origin, $allowed);
                if (!$isAllowed) {
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $origin)) {
                            $isAllowed = true;
                            break;
                        }
                    }
                }

                if ($isAllowed) {
                    $response->headers->set('Access-Control-Allow-Origin', $origin);
                    $response->headers->set('Access-Control-Allow-Credentials', 'true');
                    $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
                    $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, Accept, Origin, X-XSRF-TOKEN');
                    $response->headers->set('Access-Control-Max-Age', '86400');
                    $existingVary = $response->headers->get('Vary');
                    $response->headers->set('Vary', $existingVary ? "$existingVary, Origin" : 'Origin');
                }
            }
        }

        return $response;
    }
}
