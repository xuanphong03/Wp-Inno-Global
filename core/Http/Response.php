<?php

namespace App\Core\Http;

use WP_REST_Response;

class Response
{
    /**
     * Return success response
     *
     * @param mixed $data
     * @param string $message
     * @param int $status
     * @return WP_REST_Response
     */
    public static function success($data = null, string $message = '', int $status = 200): WP_REST_Response
    {
        $response = [
            'success' => true,
            'data' => $data,
        ];

        if (!empty($message)) {
            $response['message'] = $message;
        }

        return new WP_REST_Response($response, $status);
    }

    /**
     * Return error response
     *
     * @param string $message
     * @param int $status
     * @param mixed $errors
     * @return WP_REST_Response
     */
    public static function error(string $message, int $status = 400, $errors = null): WP_REST_Response
    {
        $response = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== null) {
            $response['errors'] = $errors;
        }

        return new WP_REST_Response($response, $status);
    }

    /**
     * Return not found response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    public static function notFound(string $message = 'Resource not found'): WP_REST_Response
    {
        return self::error($message, 404);
    }

    /**
     * Return unauthorized response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    public static function unauthorized(string $message = 'Unauthorized'): WP_REST_Response
    {
        return self::error($message, 401);
    }

    /**
     * Return forbidden response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    public static function forbidden(string $message = 'Forbidden'): WP_REST_Response
    {
        return self::error($message, 403);
    }

    /**
     * Return validation error response
     *
     * @param string $message
     * @param array $errors
     * @return WP_REST_Response
     */
    public static function validationError(string $message = 'Validation failed', array $errors = []): WP_REST_Response
    {
        return self::error($message, 422, $errors);
    }

    /**
     * Return server error response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    public static function serverError(string $message = 'Internal server error'): WP_REST_Response
    {
        return self::error($message, 500);
    }
}

