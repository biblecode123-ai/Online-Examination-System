<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureXSource
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Check for X-Source header
        $source = $request->header('X-Source');

        // 2. If no header, try to extract from subdomain
        if (!$source) {
            $host = $request->getHost();
            $parts = explode('.', $host);
            
            // Assuming the structure is subdomain.ofijan.com or subdomain.localhost
            // We take the first part if there are more than 2 parts
            if (count($parts) > 2) {
                $source = $parts[0];
            }
        }

        // 3. Store source in request for easy access
        if ($source) {
            $request->merge(['source_context' => $source]);
            
            // You might also want to set it in a singleton or global config
            config(['app.source_context' => $source]);
        }

        $response = $next($request);

        // 4. Add the source to the response header for verification
        if ($source) {
            $response->headers->set('X-Source-Processed', $source);
        }

        return $response;
    }
}
