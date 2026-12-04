<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string|null
     */
    protected function redirectTo($request)
    {
        // For API requests, always return null to trigger unauthorized response
        if ($request->expectsJson() || $request->is('api/*')) {
            return null;
        }
        
        // For web requests, check if login route exists before using it
        try {
            return route('login');
        } catch (\Exception $e) {
            // If login route doesn't exist, return null
            return null;
        }
    }

    /**
     * Handle unauthenticated requests for API
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  array  $guards
     * @return void
     */
    protected function unauthenticated($request, array $guards)
    {
        throw new \Illuminate\Auth\AuthenticationException(
            'Unauthenticated. Please login to access this resource.',
            $guards
        );
    }
}
