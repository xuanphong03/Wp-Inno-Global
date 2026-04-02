<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\AuthServiceFactory;
use App\Services\SocialLoginService;
use App\Services\UserService;
use App\Services\TokenService;
use App\Services\SessionService;
use App\Core\Http\RequestHelper;
use WP_REST_Request;

class AuthController extends BaseController
{
    protected $authService;
    protected $socialLoginService;

    public function __construct()
    {
        $this->authService = AuthServiceFactory::getInstance();

        if (!$this->authService) {
            error_log('AuthService is not available. Please run: composer install');
        }

        // Initialize SocialLoginService if AuthService is available
        if ($this->authService) {
            try {
                $tokenService = new TokenService();
                $userService = new UserService();
                $sessionService = new SessionService();
                $this->socialLoginService = new SocialLoginService(
                    $this->authService,
                    $userService,
                    $tokenService,
                    $sessionService
                );
            } catch (\Exception $e) {
                error_log('Failed to initialize SocialLoginService: ' . $e->getMessage());
                $this->socialLoginService = null;
            }
        }
    }

    /**
     * User login
     */
    public function login(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $email = RequestHelper::getString($request, 'email');
        $username = RequestHelper::getString($request, 'username');
        $password = RequestHelper::getString($request, 'password');
        $deviceInfo = RequestHelper::get($request, 'device_info');

        if (empty($password)) {
            return $this->error('Password is required', 400);
        }

        $result = null;
        if (!empty($email)) {
            $result = $this->authService->login($email, $password, $deviceInfo);
        } elseif (!empty($username)) {
            $enableUsernameLogin = get_option('okhub_jwt_enable_username_login', false);
            if (!$enableUsernameLogin) {
                return $this->error('Username login is disabled', 400);
            }
            $result = $this->authService->loginWithUsername($username, $password, $deviceInfo);
        } else {
            return $this->error('Email or username is required', 400);
        }

        if (isset($result['success']) && $result['success']) {
            // Merge user data and token into single data object
            $userData = $result['data'] ?? [];
            $tokenData = $result['token'] ?? null;
            $responseData = array_merge($userData, [
                'token' => $tokenData,
                'accessToken' => $tokenData['accessToken'] ?? null
            ]);
            return $this->success($responseData, $result['message'] ?? 'Login successfully', 200);
        }

        $status = $result['status'] ?? 401;
        return $this->error($result['message'] ?? 'Login failed', $status);
    }

    /**
     * User registration
     */
    public function register(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        try {
            $validated = $this->validate($request, [
                'username' => 'required|min:3',
                'email' => 'required|email',
                'password' => 'required|min:6'
            ]);

            $firstName = RequestHelper::getString($request, 'first_name', '');
            $result = $this->authService->register(
                $validated['username'],
                $validated['email'],
                $validated['password'],
                $firstName
            );

            if (isset($result['success']) && $result['success']) {
                return $this->success($result['data'] ?? null, $result['message'] ?? 'Registration successful', 201);
            }

            $status = $result['status'] ?? 422;
            return $this->error($result['message'] ?? 'Registration failed', $status);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Refresh access token
     */
    public function refresh(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $refreshToken = RequestHelper::getString($request, 'refresh_token');

        if (empty($refreshToken)) {
            return $this->error('Refresh token is required', 400);
        }

        $result = $this->authService->refreshToken($refreshToken);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result['token'] ?? null, $result['message'] ?? 'Token refreshed successfully');
        }

        return $this->error($result['message'] ?? 'Token refresh failed', 401);
    }

    /**
     * Verify access token
     */
    public function verify(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        $result = $this->authService->verifyToken($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success([
                'user_id' => $result['user_id'] ?? null,
                'payload' => $result['payload'] ?? null
            ], 'Token is valid');
        }

        return $this->error($result['message'] ?? 'Token is invalid', 401);
    }

    /**
     * Get current user profile
     */
    public function me(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        $result = $this->authService->getCurrentUser($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result['data'] ?? null);
        }

        $status = $result['status'] ?? 401;
        return $this->error($result['message'] ?? 'Failed to get user info', $status);
    }

    /**
     * User logout
     */
    public function logout(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        $result = $this->authService->logout($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success(null, $result['message'] ?? 'Logout successfully');
        }

        return $this->error($result['message'] ?? 'Logout failed', 401);
    }

    /**
     * Logout from all devices
     */
    public function logoutAll(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        $result = $this->authService->logoutAllDevices($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success(null, $result['message'] ?? 'Logged out from all devices');
        }

        return $this->error($result['message'] ?? 'Logout failed', 401);
    }

    /**
     * Change password
     */
    public function changePassword(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        try {
            $validated = $this->validate($request, [
                'current_password' => 'required',
                'new_password' => 'required|min:6'
            ]);

            $token = $this->getTokenFromRequest($request);

            if (empty($token)) {
                return $this->error('Access token is required', 401);
            }

            // Verify token to get user ID
            $verifyResult = $this->authService->verifyToken($token);
            if (!isset($verifyResult['success']) || !$verifyResult['success']) {
                return $this->error('Invalid token', 401);
            }

            $userId = $verifyResult['user_id'];
            $result = $this->authService->changePassword(
                $userId,
                $validated['current_password'],
                $validated['new_password']
            );

            if (isset($result['success']) && $result['success']) {
                return $this->success(null, $result['message'] ?? 'Password changed successfully');
            }

            $status = $result['status'] ?? 400;
            return $this->error($result['message'] ?? 'Password change failed', $status);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Update user profile
     */
    public function updateProfile(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        // Verify token to get user ID
        $verifyResult = $this->authService->verifyToken($token);
        if (!isset($verifyResult['success']) || !$verifyResult['success']) {
            return $this->error('Invalid token', 401);
        }

        $userId = $verifyResult['user_id'];
        $data = $request->get_params();

        // Remove token from data
        unset($data['token']);

        $result = $this->authService->updateProfile($userId, $data);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result['user'] ?? null, $result['message'] ?? 'Profile updated successfully');
        }

        $status = $result['status'] ?? 400;
        return $this->error($result['message'] ?? 'Profile update failed', $status);
    }

    /**
     * Get user sessions
     */
    public function getSessions(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        $result = $this->authService->getUserSessions($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result['data'] ?? null);
        }

        $status = $result['status'] ?? 400;
        return $this->error($result['message'] ?? 'Failed to get sessions', $status);
    }

    /**
     * Forgot password
     */
    public function forgotPassword(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        // Accept `identifier` (email or username).
        // Backward compatible: accept `email` or `username` directly.
        $identifier = RequestHelper::getString($request, 'identifier');
        if (empty($identifier)) {
            $identifier = RequestHelper::getString($request, 'email');
        }
        if (empty($identifier)) {
            $identifier = RequestHelper::getString($request, 'username');
        }

        if (empty($identifier)) {
            return $this->error('Email or username is required', 400, [
                'identifier' => ['The identifier field is required.'],
            ]);
        }

        $result = $this->authService->forgotPassword($identifier);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result['data'] ?? null, $result['message'] ?? 'OTP sent');
        }

        $status = $result['status'] ?? 400;
        return $this->error($result['message'] ?? 'Failed to send OTP', $status);
    }

    /**
     * Reset password
     */
    public function resetPassword(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        try {
            $validated = $this->validate($request, [
                'token' => 'required',
                'new_password' => 'required|min:6'
            ]);

            $result = $this->authService->resetPassword(
                $validated['token'],
                $validated['new_password']
            );

            if (isset($result['success']) && $result['success']) {
                return $this->success(null, $result['message'] ?? 'Password reset successfully');
            }

            $status = $result['status'] ?? 400;
            return $this->error($result['message'] ?? 'Password reset failed', $status);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Verify OTP and reset password
     */
    public function verifyOtpAndReset(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        try {
            $validated = $this->validate($request, [
                'email' => 'required|email',
                'otp' => 'required',
                'new_password' => 'required|min:6'
            ]);

            $result = $this->authService->verifyOtpAndReset(
                $validated['email'],
                $validated['otp'],
                $validated['new_password']
            );

            if (isset($result['success']) && $result['success']) {
                return $this->success(null, $result['message'] ?? 'Password reset successfully');
            }

            $status = $result['status'] ?? 400;
            return $this->error($result['message'] ?? 'OTP verification failed', $status);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Verify OTP only (without resetting password)
     */
    public function verifyOtpOnly(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        try {
            $validated = $this->validate($request, [
                'email' => 'required|email',
                'otp' => 'required'
            ]);

            $user = get_user_by('email', $validated['email']);
            if (!$user) {
                return $this->error('User not found', 404);
            }

            $resetTokenService = new \App\Services\ResetTokenService();
            $isValid = $resetTokenService->validateOtp($user->ID, $validated['otp']);

            if ($isValid) {
                return $this->success(['valid' => true], 'OTP is valid');
            }

            return $this->error('OTP is invalid or expired', 400);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Get email by username
     */
    public function getEmailByUsername(WP_REST_Request $request)
    {
        try {
            $validated = $this->validate($request, [
                'username' => 'required'
            ]);

            $user = get_user_by('login', $validated['username']);
            if (!$user) {
                return $this->error('User not found', 404);
            }

            return $this->success(['email' => $user->user_email]);
        } catch (\App\Core\Exceptions\ValidationException $e) {
            return $this->error($e->getMessage(), 422, $e->getErrors());
        }
    }

    /**
     * Validate reset token
     */
    public function validateResetToken(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = RequestHelper::getString($request, 'token');

        if (empty($token)) {
            return $this->error('Token is required', 400);
        }

        $result = $this->authService->validateResetToken($token);

        if (isset($result['success']) && $result['success']) {
            return $this->success($result);
        }

        $status = $result['status'] ?? 400;
        return $this->error($result['message'] ?? 'Token is invalid', $status);
    }

    /**
     * Social login (Google)
     */
    public function socialLogin(WP_REST_Request $request)
    {
        if (!$this->socialLoginService) {
            return $this->error('Social login service is not available', 503);
        }

        $data = $request->get_params();
        $result = $this->socialLoginService->processGoogleLogin($data);

        if (isset($result['success']) && $result['success']) {
            // Merge user data and token into single data object
            $userData = $result['data'] ?? [];
            $tokenData = $result['token'] ?? null;
            $responseData = array_merge($userData, [
                'token' => $tokenData,
                'accessToken' => $tokenData['accessToken'] ?? null
            ]);
            return $this->success($responseData, $result['message'] ?? 'Social login successfully', 200);
        }

        $status = $result['status'] ?? 400;
        return $this->error($result['message'] ?? 'Social login failed', $status);
    }

    /**
     * Upload user avatar
     */
    public function uploadAvatar(WP_REST_Request $request)
    {
        if (!$this->authService) {
            return $this->error('Authentication service is not available', 503);
        }

        $token = $this->getTokenFromRequest($request);

        if (empty($token)) {
            return $this->error('Access token is required', 401);
        }

        // Verify token to get user ID
        $verifyResult = $this->authService->verifyToken($token);
        if (!isset($verifyResult['success']) || !$verifyResult['success']) {
            return $this->error('Invalid token', 401);
        }

        $userId = $verifyResult['user_id'];

        // Get uploaded file
        $files = $request->get_file_params();
        if (empty($files) || !isset($files['avatar'])) {
            return $this->error('Avatar file is required', 400);
        }

        $file = $files['avatar'];

        // Validate file
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return $this->error('Invalid file upload', 400);
        }

        // Validate file type
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
        $fileType = $file['type'];
        if (!in_array($fileType, $allowedTypes)) {
            return $this->error('Invalid file type. Allowed types: jpeg, jpg, png, gif, webp', 400);
        }

        // Validate file size (max 5MB)
        $maxSize = 5 * 1024 * 1024; // 5MB in bytes
        if ($file['size'] > $maxSize) {
            return $this->error('File size exceeds maximum limit of 5MB', 400);
        }

        // Validate file is actually an image
        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false) {
            return $this->error('File is not a valid image', 400);
        }

        // Get old avatar URL to delete later
        $oldAvatarUrl = get_user_meta($userId, 'avatar_url', true);

        // Include WordPress file handling functions
        require_once(ABSPATH . 'wp-admin/includes/file.php');

        // Get upload directory info
        $uploadDir = wp_upload_dir();
        $avatarsDir = $uploadDir['basedir'] . '/avatars';

        // Create avatars directory if it doesn't exist
        if (!file_exists($avatarsDir)) {
            wp_mkdir_p($avatarsDir);
        }

        // Setup custom upload directory for avatars
        add_filter('upload_dir', function ($dirs) {
            $dirs['subdir'] = '/avatars';
            $dirs['path'] = $dirs['basedir'] . '/avatars';
            $dirs['url'] = $dirs['baseurl'] . '/avatars';
            return $dirs;
        });

        // Prepare upload overrides
        $uploadOverrides = [
            'test_form' => false,
            'unique_filename_callback' => function ($dir, $name, $ext) use ($userId) {
                // Generate unique filename: user_id_timestamp_random.ext
                $timestamp = time();
                $random = wp_generate_password(8, false);
                return $userId . '_' . $timestamp . '_' . $random . $ext;
            }
        ];

        // Handle file upload
        $uploadResult = wp_handle_upload($file, $uploadOverrides);

        // Remove custom upload directory filter
        remove_all_filters('upload_dir');

        // Check for upload errors
        if (isset($uploadResult['error'])) {
            return $this->error('Upload failed: ' . $uploadResult['error'], 400);
        }

        // Get uploaded file URL
        $avatarUrl = $uploadResult['url'];

        // Delete old avatar file if exists
        if (!empty($oldAvatarUrl)) {
            $this->deleteAvatarFile($oldAvatarUrl);
        }

        // Update user meta with new avatar URL
        update_user_meta($userId, 'avatar_url', $avatarUrl);

        return $this->success([
            'avatar_url' => $avatarUrl
        ], 'Avatar uploaded successfully');
    }

    /**
     * Delete avatar file from filesystem
     *
     * @param string $avatarUrl
     * @return void
     */
    private function deleteAvatarFile($avatarUrl)
    {
        if (empty($avatarUrl)) {
            return;
        }

        // Convert URL to file path
        $uploadDir = wp_upload_dir();
        $baseUrl = $uploadDir['baseurl'];
        $baseDir = $uploadDir['basedir'];

        // Check if URL is in uploads directory
        if (strpos($avatarUrl, $baseUrl) === 0) {
            $relativePath = str_replace($baseUrl, '', $avatarUrl);
            // Remove leading slash if exists
            $relativePath = ltrim($relativePath, '/');
            $filePath = $baseDir . '/' . $relativePath;

            // Delete file if exists
            if (file_exists($filePath) && is_file($filePath)) {
                @unlink($filePath);
            }
        }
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
            return $matches[1];
        }

        // Try to get from query parameter
        $token = RequestHelper::getString($request, 'token');
        if (!empty($token)) {
            return $token;
        }

        return null;
    }
}
