<?php

namespace App\Core\Http;

use WP_REST_Request;

class RequestHelper
{
    /**
     * Get all request parameters
     *
     * @param WP_REST_Request $request
     * @return array
     */
    public static function all(WP_REST_Request $request): array
    {
        return $request->get_params();
    }

    /**
     * Get request parameter by key
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public static function get(WP_REST_Request $request, string $key, $default = null)
    {
        $params = $request->get_params();
        return $params[$key] ?? $default;
    }

    /**
     * Get integer parameter
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @param int $default
     * @return int
     */
    public static function getInt(WP_REST_Request $request, string $key, int $default = 0): int
    {
        $value = self::get($request, $key, $default);
        return (int) $value;
    }

    /**
     * Get string parameter
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @param string $default
     * @return string
     */
    public static function getString(WP_REST_Request $request, string $key, string $default = ''): string
    {
        $value = self::get($request, $key, $default);
        return sanitize_text_field($value);
    }

    /**
     * Get array parameter
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @param array $default
     * @return array
     */
    public static function getArray(WP_REST_Request $request, string $key, array $default = []): array
    {
        $value = self::get($request, $key, $default);
        
        if (is_string($value)) {
            return explode(',', $value);
        }
        
        return is_array($value) ? $value : $default;
    }

    /**
     * Get boolean parameter
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @param bool $default
     * @return bool
     */
    public static function getBool(WP_REST_Request $request, string $key, bool $default = false): bool
    {
        $value = self::get($request, $key, $default);
        
        if (is_bool($value)) {
            return $value;
        }
        
        if (is_string($value)) {
            return in_array(strtolower($value), ['true', '1', 'yes', 'on']);
        }
        
        return (bool) $value;
    }

    /**
     * Check if request has parameter
     *
     * @param WP_REST_Request $request
     * @param string $key
     * @return bool
     */
    public static function has(WP_REST_Request $request, string $key): bool
    {
        $params = $request->get_params();
        return isset($params[$key]);
    }

    /**
     * Get pagination parameters
     *
     * @param WP_REST_Request $request
     * @return array
     */
    public static function getPagination(WP_REST_Request $request): array
    {
        return [
            'page' => self::getInt($request, 'page', 1),
            'per_page' => self::getInt($request, 'per_page', 10),
        ];
    }
}

