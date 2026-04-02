<?php

namespace App\Core;

use App\Services\AuthServiceFactory;
use App\Services\TokenService;
use App\Services\SessionService;

/**
 * Main theme class to handle initialization and hooks
 */
class Theme
{
    private $authService;
    private $tokenService;
    private $sessionService;

    public function __construct()
    {
        $this->initHooks();
    }

    /**
     * Initialize WordPress hooks
     */
    private function initHooks()
    {
        // Initialize services after WordPress is ready
        add_action('init', [$this, 'initServices']);

        // Add JWT authentication to WordPress
        add_filter('authenticate', [$this, 'authenticateJwt'], 10, 3);
        add_filter('determine_current_user', [$this, 'determineCurrentUser'], 10, 1);

        // Add custom login/logout hooks
        add_action('wp_logout', [$this, 'onUserLogout']);

        // Add automatic cleanup of expired tokens
        add_action('wp_scheduled_delete', [$this, 'cleanupExpiredTokens']);
    }

    /**
     * Initialize services
     */
    public function initServices()
    {
        $this->authService = AuthServiceFactory::getInstance();
        
        if ($this->authService) {
            // Get services from AuthService (via reflection or create new instances)
            $this->sessionService = new SessionService();
            $this->tokenService = new TokenService($this->sessionService);
        }
    }

    /**
     * JWT authentication filter
     */
    public function authenticateJwt($user, $username, $password)
    {
        // Skip if already authenticated
        if ($user instanceof \WP_User) {
            return $user;
        }

        // Check if services are initialized
        if (!$this->authService) {
            return $user;
        }

        // Check for JWT token in headers
        $token = $this->getJwtTokenFromHeaders();
        if ($token) {
            $result = $this->authService->verifyToken($token);
            if (isset($result['success']) && $result['success']) {
                $user = \get_user_by('ID', $result['user_id']);
                if ($user) {
                    return $user;
                }
            }
        }

        return $user;
    }

    /**
     * Determine current user from JWT token
     */
    public function determineCurrentUser($user)
    {
        // Skip if already determined
        if ($user instanceof \WP_User) {
            return $user;
        }

        // Check for JWT token in headers
        $token = $this->getJwtTokenFromHeaders();
        if ($token && $this->authService) {
            $result = $this->authService->verifyToken($token);
            if (isset($result['success']) && $result['success']) {
                $user = \get_user_by('ID', $result['user_id']);
                if ($user) {
                    return $user;
                }
            }
        }

        return $user;
    }

    /**
     * Get JWT token from request headers
     */
    private function getJwtTokenFromHeaders()
    {
        // Check Authorization header
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $auth = $_SERVER['HTTP_AUTHORIZATION'];
            if (preg_match('/Bearer\s+(.*)$/i', $auth, $matches)) {
                return trim($matches[1]);
            }
        }

        // Check for custom header
        if (isset($_SERVER['HTTP_X_JWT_TOKEN'])) {
            return $_SERVER['HTTP_X_JWT_TOKEN'];
        }

        return null;
    }

    /**
     * Handle user logout
     */
    public function onUserLogout()
    {
        // Clear JWT tokens from user meta
        $user_id = \get_current_user_id();
        if ($user_id) {
            \delete_user_meta($user_id, '_jwt_tokens');
        }
    }

    /**
     * Cleanup expired tokens from blacklist
     */
    public function cleanupExpiredTokens()
    {
        if ($this->tokenService) {
            $this->tokenService->cleanupExpiredTokens();
        }

        if ($this->sessionService) {
            $this->sessionService->cleanupExpiredSessions();
            $this->sessionService->cleanupOrphanedSessions();
        }
    }
}

