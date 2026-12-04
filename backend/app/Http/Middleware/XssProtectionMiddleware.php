<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * XSS Protection Middleware
 *
 * SECURITY: This middleware sanitizes all user input to prevent XSS attacks
 * by removing HTML tags and special characters from string inputs.
 */
class XssProtectionMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Get all input data
        $input = $request->all();

        // Sanitize each input value
        array_walk_recursive($input, function (&$value, $key) {
            // Only sanitize string values
            if (is_string($value)) {
                // Remove HTML tags and special characters
                $value = htmlspecialchars(strip_tags($value), ENT_QUOTES, 'UTF-8');
                
                // Remove potentially dangerous JavaScript patterns
                $value = preg_replace('/<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/mi', '', $value);
                
                // Remove JavaScript event handlers
                $value = preg_replace('/on\w+\s*=\s*["\']?[^"\']*["\']?/i', '', $value);
                
                // Remove javascript: protocol
                $value = preg_replace('/javascript\s*:/i', '', $value);
            }
        });

        // Replace the request input with sanitized data
        $request->merge($input);

        return $next($request);
    }
}
