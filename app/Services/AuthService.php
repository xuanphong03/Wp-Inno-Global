<?php

namespace App\Services;

/**
 * Main authentication service
 */
class AuthService
{
    private $tokenService;
    private $userService;
    private $emailService;
    private $resetTokenService;
    private $sessionService;

    public function __construct(
        TokenService $tokenService,
        UserService $userService,
        EmailService $emailService,
        ?SessionService $sessionService = null
    ) {
        $this->tokenService = $tokenService;
        $this->userService = $userService;
        $this->emailService = $emailService;
        $this->sessionService = $sessionService;
        $this->resetTokenService = new \App\Services\ResetTokenService();

        // Create password reset table if not exists
        $this->resetTokenService->createTableIfNotExists();
    }

    /**
     * User login with email and password
     */
    public function login($email, $password, $deviceInfo = null)
    {
        // Find user by email
        $user = $this->userService->findByEmail($email);
        if (!$user) {
            return $this->errorResponse('Email không tồn tại trong hệ thống', 404);
        }
        if (get_user_meta($user->ID, 'user_status', true) === 'deactive') {
            return $this->errorResponse('Tài khoản đã bị vô hiệu hóa', 401);
        }
        // Verify password
        if (!$this->userService->verifyPassword($user->ID, $password)) {
            return $this->errorResponse('Mật khẩu không chính xác', 401);
        }

        return $this->processLoginSuccess($user, $deviceInfo);
    }

    /**
     * User login with username and password
     */
    public function loginWithUsername($username, $password, $deviceInfo = null)
    {
        // Find user by username
        $user = $this->userService->findByUsername($username);
        if (!$user) {
            return $this->errorResponse('Username không tồn tại trong hệ thống', 404);
        }
        if (get_user_meta($user->ID, 'user_status', true) === 'deactive') {
            return $this->errorResponse('Tài khoản đã bị vô hiệu hóa', 401);
        }
        // Verify password
        if (!$this->userService->verifyPassword($user->ID, $password)) {
            return $this->errorResponse('Mật khẩu không chính xác', 401);
        }

        return $this->processLoginSuccess($user, $deviceInfo);
    }

    /**
     * Process successful login
     */
    private function processLoginSuccess($user, $deviceInfo = null)
    {
        // Generate session ID first
        $sessionId = null;
        if ($this->sessionService) {
            $sessionId = $this->sessionService->generateSessionId();
        }

        // Generate tokens with session_id
        $tokens = $this->tokenService->generateTokens($user->ID, $sessionId);
        $userInfo = $this->userService->getPublicInfo($user);

        // WordPress hook: pre_session_creation
        $sessionData = [
            'user_id' => $user->ID,
            'session_id' => $sessionId,
            'device_info' => $deviceInfo ?: $this->sessionService->getDeviceInfo(),
            'tokens' => $tokens
        ];
        $sessionData = \apply_filters('okhub_jwt_pre_session_creation', $sessionData);

        // Create session for multi-device support
        if ($this->sessionService && $sessionData['session_id']) {
            $this->sessionService->createSession(
                $sessionData['user_id'],
                $sessionData['session_id'],
                $sessionData['device_info'],
                $sessionData['tokens']
            );
        }

        // WordPress action: session_created
        \do_action('okhub_jwt_session_created', $sessionData);

        // Prepare response data
        $responseData = [
            'success' => true,
            'message' => 'Login successfully',
            'data' => $userInfo,
            'token' => $this->formatTokenResponse($tokens)
        ];

        // WordPress hook: post_login_success
        $responseData = \apply_filters('okhub_jwt_post_login_success', $responseData);

        // WordPress action: login_success
        \do_action('okhub_jwt_login_success', $responseData, $user);

        return $responseData;
    }

    /**
     * Refresh access token
     */
    public function refreshToken($refreshToken)
    {
        $tokens = $this->tokenService->refreshAccessToken($refreshToken);

        if ($tokens) {
            return [
                'success' => true,
                'message' => 'Token refreshed successfully',
                'token' => $this->formatTokenResponse($tokens)
            ];
        }

        return $this->errorResponse('Refresh token không hợp lệ hoặc đã hết hạn', 401);
    }

    /**
     * Verify access token
     */
    public function verifyToken($token)
    {
        // Check if token is blacklisted
        if ($this->tokenService->isTokenBlacklisted($token)) {
            return $this->errorResponse('Token đã bị vô hiệu hóa');
        }

        $decoded = $this->tokenService->validateAccessToken($token);

        if ($decoded) {
            return [
                'success' => true,
                'user_id' => $decoded['user_id'],
                'payload' => $decoded
            ];
        }

        return $this->errorResponse('Token không hợp lệ hoặc đã hết hạn');
    }

    /**
     * Get current user info
     */
    public function getCurrentUser($token)
    {
        $verifyResult = $this->verifyToken($token);

        if (!$verifyResult['success']) {
            return $verifyResult;
        }

        $user = $this->userService->findById($verifyResult['user_id']);
        if (!$user) {
            return $this->errorResponse('User không tồn tại', 404);
        }

        return [
            'success' => true,
            'data' => $this->userService->getPublicInfo($user)
        ];
    }

    /**
     * User registration
     */
    public function register($username, $email, $password, $firstName = '')
    {
        // Check if username already exists
        if ($this->userService->usernameExists($username)) {
            return $this->errorResponse('Username đã được sử dụng', 422);
        }

        // Check if email already exists
        if ($this->userService->emailExists($email)) {
            return $this->errorResponse('Email đã được sử dụng', 422);
        }

        // Prepare user data
        $userData = [
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'first_name' => $firstName
        ];

        // WordPress hook: pre_user_registration
        $userData = \apply_filters('okhub_jwt_pre_user_registration', $userData);

        // Create user
        $user = $this->userService->create($userData);

        if (\is_wp_error($user)) {
            return $this->errorResponse($user->get_error_message());
        }

        // WordPress hook: post_user_registration
        $user = \apply_filters('okhub_jwt_post_user_registration', $user);

        // WordPress action: user_registered
        \do_action('okhub_jwt_user_registered', $user);

        // Generate tokens for new user
        $tokens = $this->tokenService->generateTokens($user->ID);
        $userInfo = $this->userService->getPublicInfo($user);

        // WordPress hook: pre_welcome_email
        $emailData = [
            'email' => $email,
            'username' => $username,
            'user' => $user
        ];
        $emailData = \apply_filters('okhub_jwt_pre_welcome_email', $emailData);

        // Send welcome email
        $this->emailService->sendWelcomeEmail($emailData['email'], $emailData['username']);

        // WordPress action: welcome_email_sent
        \do_action('okhub_jwt_welcome_email_sent', $emailData);

        // Prepare response data
        $responseData = [
            'success' => true,
            'message' => 'Register successfully',
            'data' => $userInfo,
            'token' => $this->formatTokenResponse($tokens)
        ];

        // WordPress hook: post_registration_complete
        $responseData = \apply_filters('okhub_jwt_post_registration_complete', $responseData);

        // WordPress action: registration_complete
        \do_action('okhub_jwt_registration_complete', $responseData, $user);

        return $responseData;
    }

    /**
     * Generate username from email
     */
    private function generateUsernameFromEmail($email)
    {
        $username = strtolower(explode('@', $email)[0]);
        $baseUsername = $username;
        $counter = 1;

        // Check if username exists and create unique username
        while ($this->userService->usernameExists($username)) {
            $username = $baseUsername . $counter;
            $counter++;
        }

        return $username;
    }

    /**
     * User logout
     */
    public function logout($token)
    {
        $decoded = $this->tokenService->validateAccessToken($token);
        if ($decoded) {
            $userId = $decoded['user_id'];
            $sessionId = $decoded['session_id'] ?? null;

            // Always blacklist current access token
            $this->tokenService->blacklistToken($token, $userId);

            if ($sessionId && $this->sessionService) {
                // Logout specific session/device using session_id from token
                $this->revokeRefreshTokenFromSession($sessionId, $userId);

                return [
                    'success' => true,
                    'message' => 'Đăng xuất thiết bị thành công'
                ];
            } else {
                // Logout current token only (no session_id)
                // Clean up any orphaned sessions and tokens
                $this->cleanupOrphanedData($userId);

                return [
                    'success' => true,
                    'message' => 'Đăng xuất thành công'
                ];
            }
        }

        return [
            'success' => true,
            'message' => 'Đăng xuất thành công'
        ];
    }

    /**
     * Get user active sessions
     */
    public function getUserSessions($token)
    {
        if (!$this->sessionService) {
            return $this->errorResponse('Session service not available', 500);
        }

        $decoded = $this->tokenService->validateAccessToken($token);
        if (!$decoded) {
            return $this->errorResponse('Token không hợp lệ', 401);
        }

        $userId = $decoded['user_id'];
        $currentSessionId = $decoded['session_id'] ?? null;

        // Clean up expired and orphaned sessions first (but preserve current session)
        $expiredCount = $this->sessionService->cleanupExpiredSessionsForUser($userId);
        $orphanedCount = $this->sessionService->cleanupOrphanedSessionsForUser($userId, $currentSessionId);



        // Get all sessions (including inactive ones)
        $sessions = $this->sessionService->getAllUserSessions($userId);

        // Add current session indicator and status
        if ($sessions) {
            foreach ($sessions as &$session) {
                $session->is_current = ($session->session_id === $currentSessionId);
                $session->status = $session->is_active ? 'active' : 'inactive';
                $session->is_expired = (strtotime($session->expires_at) < strtotime(\current_time('mysql')));
            }
        }

        return [
            'success' => true,
            'data' => $sessions
        ];
    }

    /**
     * Force logout all devices
     */
    public function logoutAllDevices($token)
    {
        if (!$this->sessionService) {
            return $this->errorResponse('Session service not available', 500);
        }

        $decoded = $this->tokenService->validateAccessToken($token);
        if (!$decoded) {
            return $this->errorResponse('Token không hợp lệ', 401);
        }

        $userId = $decoded['user_id'];
        $sessionId = $decoded['session_id'] ?? null;

        // Revoke all tokens from all sessions first
        $this->revokeAllTokensFromSessions($userId);

        // Delete all sessions completely
        $this->sessionService->deleteAllUserSessions($userId);

        // Blacklist current token
        $this->tokenService->blacklistToken($token, $userId);

        return [
            'success' => true,
            'message' => 'Đã đăng xuất tất cả thiết bị'
        ];
    }

    /**
     * Revoke refresh token from session
     */
    private function revokeRefreshTokenFromSession($sessionId, $userId)
    {
        if (!$this->sessionService) {
            return false;
        }

        // Get session details
        $session = $this->sessionService->getSessionById($sessionId);
        if (!$session) {
            return false;
        }

        // Revoke both access and refresh tokens from session
        if ($session->access_token) {
            $this->tokenService->blacklistToken($session->access_token, $userId);
        }

        if ($session->refresh_token) {
            $this->tokenService->blacklistToken($session->refresh_token, $userId);
        }

        // Delete the session completely from database
        $this->sessionService->deleteSession($sessionId, $userId);

        return true;
    }

    /**
     * Revoke all tokens from all user sessions
     */
    private function revokeAllTokensFromSessions($userId)
    {
        if (!$this->sessionService) {
            return false;
        }

        // Get all active sessions for user
        $sessions = $this->sessionService->getUserSessions($userId);

        // Batch blacklist tokens for better performance
        $tokensToBlacklist = [];
        foreach ($sessions as $session) {
            if ($session->access_token) {
                $tokensToBlacklist[] = $session->access_token;
            }
            if ($session->refresh_token) {
                $tokensToBlacklist[] = $session->refresh_token;
            }
        }

        // Batch blacklist all tokens at once
        if (!empty($tokensToBlacklist)) {
            $this->tokenService->batchBlacklistTokens($tokensToBlacklist, $userId);
        }

        return true;
    }

    /**
     * Forgot password
     */
    public function forgotPassword($identifier)
    {
        $identifier = is_string($identifier) ? trim($identifier) : '';
        $identifierType = null; // 'email' | 'username'

        // Accept either email or username. If username is provided, we send OTP to the
        // user's real email address.
        if ($identifier !== '' && \is_email($identifier)) {
            $identifierType = 'email';
            $user = $this->userService->findByEmail($identifier);
        } else {
            $identifierType = 'username';
            $user = $this->userService->findByUsername($identifier);
        }

        if (!$user) {
            // Don't return error to prevent account enumeration attack
            return [
                'success' => true,
                'message' => 'Nếu tài khoản tồn tại trong hệ thống, bạn sẽ nhận được mã OTP đặt lại mật khẩu',
                'data' => null,
            ];
        }

        // Create OTP (numeric) instead of token
        $resetToken = $this->resetTokenService->createOtp($user->ID);

        // Send email
        $emailSent = $this->emailService->sendResetPasswordEmail($user->user_email, $resetToken);

        if (!$emailSent) {
            return $this->errorResponse('Không thể gửi email. Vui lòng thử lại sau.');
        }

        $data = null;
        if ($identifierType === 'username') {
            $data = [
                'email_masked' => $this->maskEmail($user->user_email),
            ];
        }

        return [
            'success' => true,
            'message' => 'Mã OTP đã được gửi đến email của bạn',
            'data' => $data,
        ];
    }

    private function maskEmail(string $email): string
    {
        $email = trim($email);
        if ($email === '' || strpos($email, '@') === false) {
            return '***';
        }

        [$local, $domain] = explode('@', $email, 2);
        $local = (string) $local;
        $domain = (string) $domain;

        // Mask local part
        $localLen = strlen($local);
        if ($localLen <= 2) {
            $maskedLocal = str_repeat('*', max(1, $localLen));
        } else {
            $maskedLocal = substr($local, 0, 1) . str_repeat('*', $localLen - 2) . substr($local, -1);
        }

        // Mask domain (keep TLD if possible)
        $domainParts = explode('.', $domain);
        if (count($domainParts) >= 2) {
            $tld = array_pop($domainParts);
            $root = array_pop($domainParts);
            $maskedRoot = substr($root, 0, 1) . str_repeat('*', max(1, strlen($root) - 1));
            $maskedDomain = $maskedRoot . '.' . $tld;
        } else {
            $maskedDomain = substr($domain, 0, 1) . str_repeat('*', max(1, strlen($domain) - 1));
        }

        return $maskedLocal . '@' . $maskedDomain;
    }

    /**
     * Reset password with token
     */
    public function resetPassword($token, $newPassword)
    {
        // Validate password
        if (strlen($newPassword) < 6) {
            return $this->errorResponse('Mật khẩu phải có ít nhất 6 ký tự', 422);
        }

        // Validate token (still support flow by token)
        $userId = $this->resetTokenService->validateResetToken($token);
        if (!$userId) {
            return $this->errorResponse('Token không hợp lệ hoặc đã hết hạn', 400);
        }

        // Get user info
        $user = $this->userService->findById($userId);
        if (!$user) {
            return $this->errorResponse('User không tồn tại', 404);
        }

        // Update password
        $result = $this->userService->changePassword($userId, $newPassword);
        if (\is_wp_error($result)) {
            return $this->errorResponse('Không thể cập nhật mật khẩu');
        }

        // Mark token as used
        $this->resetTokenService->markTokenAsUsed($token);

        // Clear auth cookies and sessions to avoid old cookies working
        \wp_clear_auth_cookie();
        if (function_exists('wp_destroy_current_session')) {
            \wp_destroy_current_session();
        }

        // Send password changed notification email
        $this->emailService->sendPasswordChangedEmail($user->user_email);

        return [
            'success' => true,
            'message' => 'Mật khẩu đã được đặt lại thành công'
        ];
    }

    /**
     * Verify OTP and reset password
     */
    public function verifyOtpAndReset($email, $otp, $newPassword)
    {
        // Validate
        if (strlen($newPassword) < 6) {
            return $this->errorResponse('Mật khẩu phải có ít nhất 6 ký tự', 422);
        }

        $user = $this->userService->findByEmail($email);
        if (!$user) {
            return $this->errorResponse('Email không tồn tại trong hệ thống', 404);
        }

        $isValid = $this->resetTokenService->validateOtp($user->ID, $otp);
        if (!$isValid) {
            return $this->errorResponse('OTP không hợp lệ hoặc đã hết hạn', 400);
        }

        // Update password
        $result = $this->userService->changePassword($user->ID, $newPassword);
        if (\is_wp_error($result)) {
            return $this->errorResponse('Không thể cập nhật mật khẩu');
        }

        // Revoke all existing reset tokens for security
        $this->resetTokenService->revokeUserTokens($user->ID);

        // Send password changed notification email
        $this->emailService->sendPasswordChangedEmail($user->user_email);

        return [
            'success' => true,
            'message' => 'Đổi mật khẩu thành công'
        ];
    }

    /**
     * Validate reset token
     */
    public function validateResetToken($token)
    {
        $userId = $this->resetTokenService->validateResetToken($token);

        if (!$userId) {
            return $this->errorResponse('Token không hợp lệ hoặc đã hết hạn', 400);
        }

        $user = $this->userService->findById($userId);
        if (!$user) {
            return $this->errorResponse('User không tồn tại', 404);
        }

        return [
            'success' => true,
            'valid' => true,
            'user_email' => $user->user_email
        ];
    }

    /**
     * Change password for logged in user
     */
    public function changePassword($userId, $currentPassword, $newPassword)
    {
        // Validate new password
        if (strlen($newPassword) < 6) {
            return $this->errorResponse('Mật khẩu mới phải có ít nhất 6 ký tự', 422);
        }

        // Get user info
        $user = $this->userService->findById($userId);
        if (!$user) {
            return $this->errorResponse('User không tồn tại', 404);
        }

        // Verify current password
        if (!$this->userService->verifyPassword($userId, $currentPassword)) {
            return $this->errorResponse('Mật khẩu hiện tại không chính xác', 401);
        }

        // Check if new password is different from current
        if ($this->userService->verifyPassword($userId, $newPassword)) {
            return $this->errorResponse('Mật khẩu mới không được trùng với mật khẩu hiện tại', 422);
        }

        // Update password
        $result = $this->userService->changePassword($userId, $newPassword);
        if (\is_wp_error($result)) {
            return $this->errorResponse('Không thể cập nhật mật khẩu');
        }

        // Send password changed notification email
        $this->emailService->sendPasswordChangedEmail($user->user_email);

        return [
            'success' => true,
            'message' => 'Mật khẩu đã được thay đổi thành công'
        ];
    }

    /**
     * Update user profile
     */
    public function updateProfile($userId, $data)
    {
        // Get user info
        $user = $this->userService->findById($userId);
        if (!$user) {
            return $this->errorResponse('User không tồn tại', 404);
        }

        // Update profile
        $result = $this->userService->updateProfile($userId, $data);
        if (\is_wp_error($result)) {
            return $this->errorResponse('Không thể cập nhật thông tin user: ' . $result->get_error_message());
        }

        // Get updated user info
        $updatedUser = $this->userService->findById($userId);
        $userInfo = $this->userService->getPublicInfo($updatedUser);

        return [
            'success' => true,
            'user' => $userInfo,
            'message' => 'Thông tin đã được cập nhật thành công'
        ];
    }

    /**
     * Helper method for success response
     */
    private function successResponse($data)
    {
        return [
            'success' => true,
            'data' => $data
        ];
    }

    /**
     * Helper method for error response
     */
    private function errorResponse($message, $code = 400)
    {
        return [
            'success' => false,
            'code' => $this->getErrorCode($code, $message),
            'message' => $message,
            'status' => $code
        ];
    }

    /**
     * Get error code based on HTTP status and message
     */
    private function getErrorCode($status, $message = '')
    {
        switch ($status) {
            case 400:
                if (strpos($message, 'email') !== false && strpos($message, 'sử dụng') !== false) {
                    return 'email_exists';
                }
                if (strpos($message, 'mật khẩu') !== false && strpos($message, 'ít nhất') !== false) {
                    return 'password_too_short';
                }
                if (strpos($message, 'Token') !== false) {
                    return 'invalid_token';
                }
                return 'bad_request';
            case 401:
                if (strpos($message, 'mật khẩu') !== false && strpos($message, 'chính xác') !== false) {
                    return 'incorrect_password';
                }
                if (strpos($message, 'Refresh token') !== false) {
                    return 'invalid_refresh_token';
                }
                if (strpos($message, 'Token') !== false) {
                    return 'invalid_token';
                }
                return 'unauthorized';
            case 404:
                if (strpos($message, 'User') !== false) {
                    return 'user_not_found';
                }
                if (strpos($message, 'Email') !== false) {
                    return 'email_not_found';
                }
                return 'not_found';
            case 422:
                return 'validation_error';
            default:
                return 'error';
        }
    }

    /**
     * Format token response to match expected format
     */
    private function formatTokenResponse($tokens)
    {
        // Decode tokens to get payload
        $accessPayload = $this->decodeTokenPayload($tokens['access_token']);
        $refreshPayload = $this->decodeTokenPayload($tokens['refresh_token']);

        return [
            'accessToken' => $tokens['access_token'],
            'refreshToken' => $tokens['refresh_token'],
            'refreshPayload' => $refreshPayload,
            'accessPayload' => $accessPayload
        ];
    }

    /**
     * Decode JWT token to get payload
     */
    private function decodeTokenPayload($token)
    {
        try {
            $parts = explode('.', $token);
            if (count($parts) === 3) {
                $payload = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1])), true);

                // Format dates to ISO format
                if (isset($payload['iat'])) {
                    $payload['iat'] = date('c', $payload['iat']);
                }
                if (isset($payload['exp'])) {
                    $payload['exp'] = date('c', $payload['exp']);
                }

                return $payload;
            }
        } catch (\Exception $e) {
            // Return empty array if decoding fails
        }

        return [];
    }

    /**
     * Clean up orphaned data to maintain database consistency
     */
    private function cleanupOrphanedData($userId)
    {
        if (!$this->sessionService) {
            return false;
        }

        // Get all sessions for user (including inactive ones)
        $sessions = $this->sessionService->getAllUserSessions($userId);

        if ($sessions) {
            foreach ($sessions as $session) {
                // Blacklist any remaining tokens
                if ($session->access_token) {
                    $this->tokenService->blacklistToken($session->access_token, $userId);
                }
                if ($session->refresh_token) {
                    $this->tokenService->blacklistToken($session->refresh_token, $userId);
                }
            }

            // Delete all sessions for this user
            $this->sessionService->deleteAllUserSessions($userId);
        }

        // Clear any remaining user meta
        \delete_user_meta($userId, '_jwt_tokens');

        return true;
    }
}
