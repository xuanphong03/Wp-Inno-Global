<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;

class PermissionMiddleware extends Middleware
{
    protected $capability;

    public function __construct(string $capability = 'read')
    {
        $this->capability = $capability;
    }

    /**
     * Handle permission check
     *
     * @param WP_REST_Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle($request, callable $next)
    {
        if (!current_user_can($this->capability)) {
            return Response::forbidden('You do not have permission to access this resource');
        }

        return $next($request);
    }
}

