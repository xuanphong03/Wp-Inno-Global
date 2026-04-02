<?php

namespace App\Core\Middleware;

use WP_REST_Request;
use App\Core\Http\Response;
use App\Services\RateLimitService;

/**
 * Rate Limit Middleware
 * Protects endpoints from brute force attacks
 */
class RateLimitMiddleware extends Middleware
{
    private $rateLimitService;
    private $action;
    private $maxAttempts;

    public function __construct(string $action = 'default', int $maxAttempts = 5)
    {
        $this->rateLimitService = new RateLimitService();
        $this->action = $action;
        $this->maxAttempts = $maxAttempts;
    }

    /**
     * Handle rate limiting
     *
     * @param WP_REST_Request $request
     * @param callable $next
     * @return mixed
     */
    public function handle($request, callable $next)
    {
        // Get client identifier (IP address)
        $identifier = $this->getClientIdentifier($request);

        // Check if action is allowed
        if (!$this->rateLimitService->isAllowed($identifier, $this->action, $this->maxAttempts)) {
            $remaining = $this->rateLimitService->getBlockTimeRemaining($identifier, $this->action);
            
            return Response::error(
                'Too many requests. Please try again later.',
                429,
                [
                    'retry_after' => $remaining,
                    'message' => 'Rate limit exceeded. Try again in ' . ceil($remaining / 60) . ' minutes.'
                ]
            );
        }

        return $next($request);
    }

    /**
     * Get client identifier for rate limiting
     * Uses IP address with fallback to User-Agent
     *
     * @param WP_REST_Request $request
     * @return string
     */
    private function getClientIdentifier(WP_REST_Request $request): string
    {
        // Try to get real IP from various headers
        $headers = [
            'HTTP_CF_CONNECTING_IP',     // Cloudflare
            'HTTP_X_REAL_IP',           // Nginx proxy
            'HTTP_X_FORWARDED_FOR',      // Other proxy
            'REMOTE_ADDR'                // Standard
        ];

        foreach ($headers as $header) {
            if (isset($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        // Fallback to User-Agent if no valid IP
        return md5($request->get_header('User-Agent') ?: 'unknown');
    }
}
