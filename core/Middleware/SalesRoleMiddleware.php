<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;

/**
 * Sales role middleware
 * Checks if current user has 'sales' role
 */
class SalesRoleMiddleware extends Middleware
{
    /**
     * Handle sales role check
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

        // Check if user has 'sales' role
        if (!in_array('sales', $user->roles) && !in_array('administrator', $user->roles)) {
            return Response::forbidden("You must have 'sales' role to access this resource");
        }

        return $next($request);
    }
}