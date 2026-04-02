<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;
use App\Services\AuthServiceFactory;

/**
 * JWT Authentication Middleware
 * Verifies JWT token from Authorization header
 */
class JWTAuthMiddleware extends Middleware
{
    /**
     * Handle JWT authentication
     *
     * @param WP_REST_Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle($request, callable $next)
    {
        $authService = AuthServiceFactory::getInstance();
        
        if (!$authService) {
            return Response::error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return Response::unauthorized('Access token is required');
        }

        $result = $authService->verifyToken($token);

        if (!isset($result['success']) || !$result['success']) {
            return Response::unauthorized($result['message'] ?? 'Invalid or expired token');
        }

        // Set current user in WordPress context
        $userId = $result['user_id'] ?? null;
        if ($userId) {
            wp_set_current_user($userId);
        }

        // Store token info in request for later use
        $request->set_param('_jwt_user_id', $userId);
        $request->set_param('_jwt_payload', $result['payload'] ?? null);

        return $next($request);
    }

    /**
     * Get token from request header
     *
     * @param WP_REST_Request $request
     * @return string|null
     */
    private function getTokenFromRequest(WP_REST_Request $request): ?string
    {
        // Try to get from Authorization header
        $authHeader = $request->get_header('Authorization');
        if ($authHeader && preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
            return trim($matches[1]);
        }

        // Try to get from query parameter
        $token = $request->get_param('token');
        if (!empty($token)) {
            return sanitize_text_field($token);
        }

        return null;
    }
}

