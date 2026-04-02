<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;

/**
 * Role-based access control middleware
 * Checks if current user has required role
 */
class RoleMiddleware extends Middleware
{
    protected $requiredRole;

    /**
     * @param string $requiredRole Role name to check (e.g., 'sales', 'administrator')
     */
    public function __construct(string $requiredRole)
    {
        $this->requiredRole = $requiredRole;
    }

    /**
     * Handle role check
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

        // Check if user has the required role
        if (!in_array($this->requiredRole, $user->roles)) {
            return Response::forbidden("You must have '{$this->requiredRole}' role to access this resource");
        }

        return $next($request);
    }
}

