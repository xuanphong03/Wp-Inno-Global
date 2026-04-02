<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;

class AuthMiddleware extends Middleware
{
    /**
     * Handle authentication check
     *
     * @param WP_REST_Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle($request, callable $next)
    {
        if (!is_user_logged_in()) {
            return Response::unauthorized('You must be logged in to access this resource');
        }

        return $next($request);
    }
}

