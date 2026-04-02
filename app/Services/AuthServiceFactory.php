<?php

namespace App\Services;

/**
 * Factory class to create AuthService instance
 */
class AuthServiceFactory
{
    private static $instance = null;

    /**
     * Get AuthService instance
     *
     * @return AuthService|null
     */
    public static function getInstance(): ?AuthService
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        // Check if Firebase JWT library is available
        if (!class_exists('Firebase\JWT\JWT')) {
            error_log('Firebase JWT library not found. Please run: composer install');
            return null;
        }

        try {
            $tokenService = new TokenService();
            $userService = new UserService();
            $emailService = new EmailService();
            $sessionService = new SessionService();

            self::$instance = new AuthService(
                $tokenService,
                $userService,
                $emailService,
                $sessionService
            );

            return self::$instance;
        } catch (\Exception $e) {
            error_log('Failed to initialize AuthService: ' . $e->getMessage());
            return null;
        }
    }
}

