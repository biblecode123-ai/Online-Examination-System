<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @param  string  $roles  Comma-separated list of allowed role slugs (e.g. "admin,encoder")
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next, $roles)
    {
        try {
            if (! Auth::check()) {
                return response()->json([
                    'message' => 'Unauthenticated. Please login to access this resource.',
                ], 401);
            }

            $user = Auth::user();

            // Split comma-separated roles into an array
            $allowedRoles = array_map('trim', explode(',', $roles));

            $hasRequiredRole = false;
            $userRoleName = null;

            if (method_exists($user, 'hasAnyRole')) {
                $hasRequiredRole = $user->hasAnyRole($allowedRoles);
            }

            if (! $hasRequiredRole) {
                $role = $user->role;
                $userRoleName = $role?->slug ?? 'unknown';
                \Log::info("User {$user->id} with role {$userRoleName} denied access to route requiring roles: " . $roles);
                return response()->json([
                    'message' => 'Unauthorized. You do not have permission to access this resource.',
                    'required_roles' => $allowedRoles,
                    'your_role' => $userRoleName,
                ], 403);
            }

            return $next($request);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error checking permissions.',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }
}
