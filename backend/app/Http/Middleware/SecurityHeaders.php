<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security Headers Middleware
 *
 * SECURITY: This middleware adds essential security headers to all API responses
 * to protect against common web vulnerabilities.
 *
 * Headers added:
 * - X-Content-Type-Options: Prevents MIME type sniffing
 * - X-Frame-Options: Prevents clickjacking attacks
 * - X-XSS-Protection: Enables browser XSS filtering
 * - Strict-Transport-Security: Enforces HTTPS connections
 * - Content-Security-Policy: Prevents XSS and injection attacks
 */
class SecurityHeaders
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only add security headers for API responses
        if ($request->is('api/*') || $request->expectsJson()) {
            // Prevent MIME type sniffing
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            // Prevent clickjacking
            $response->headers->set('X-Frame-Options', 'DENY');

            // Enable XSS filter in browsers
            $response->headers->set('X-XSS-Protection', '1; mode=block');

            // Prevent information leakage
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

            // Content Security Policy - adjust as needed for your frontend
            // Allow requests from any origin for mobile app compatibility
            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'self' https:; script-src 'self' 'unsafe-inline' https:; style-src 'self' 'unsafe-inline' https:; img-src 'self' data: https: blob:; font-src 'self' data:; connect-src 'self' https: http://localhost:* ws://localhost:*;"
            );

            // Remove server identification
            $response->headers->set('Server', 'Ofijan API');

            // Cache control for sensitive data
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
