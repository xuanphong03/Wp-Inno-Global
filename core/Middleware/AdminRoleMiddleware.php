<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;

/**
 * Admin role middleware
 * Checks if current user has 'administrator' role
 */
class AdminRoleMiddleware extends Middleware
{
    /**
     * Handle administrator role check
     *
     * @param WP_REST_Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle($request, callable $next)
    {
        $user = wp_get_current_user();

        if (!$user || !$user->ID) {
            return Response::unauthorized('User not authenticated');
        }

        // Check if user has 'administrator' role
        if (!in_array('administrator', $user->roles)) {
            return Response::forbidden("You must have 'administrator' role to access this resource");
        }

        return $next($request);
    }
}