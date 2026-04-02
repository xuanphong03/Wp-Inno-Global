<?php

namespace App\Core\Base;

use WP_REST_Request;
use WP_REST_Response;
use App\Core\Http\Response;
use App\Core\Exceptions\ApiException;

class BaseController
{

    /**
     * Return success response
     *
     * @param mixed $data
     * @param string $message
     * @param int $status
     * @return WP_REST_Response
     */
    protected function success($data = null, string $message = '', int $status = 200): WP_REST_Response
    {
        return Response::success($data, $message, $status);
    }

    /**
     * Return error response
     *
     * @param string $message
     * @param int $status
     * @param mixed $errors
     * @return WP_REST_Response
     */
    protected function error(string $message, int $status = 400, $errors = null): WP_REST_Response
    {
        return Response::error($message, $status, $errors);
    }

    /**
     * Return not found response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    protected function notFound(string $message = 'Resource not found'): WP_REST_Response
    {
        return Response::notFound($message);
    }

    /**
     * Return unauthorized response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    protected function unauthorized(string $message = 'Unauthorized'): WP_REST_Response
    {
        return Response::unauthorized($message);
    }

    /**
     * Return forbidden response
     *
     * @param string $message
     * @return WP_REST_Response
     */
    protected function forbidden(string $message = 'Forbidden'): WP_REST_Response
    {
        return Response::forbidden($message);
    }

    /**
     * Validate request data
     *
     * @param WP_REST_Request $request
     * @param array $rules
     * @return array
     * @throws ApiException
     */
    protected function validate(WP_REST_Request $request, array $rules): array
    {
        $validator = new \App\Core\Validation\Validator($request->get_params(), $rules);
        
        if (!$validator->validate()) {
            throw new \App\Core\Exceptions\ValidationException(
                'Validation failed',
                $validator->errors()
            );
        }

        return $validator->validated();
    }

    /**
     * Add cache status header to response
     *
     * @param WP_REST_Response $response
     * @param string|null $cacheStatus 'HIT', 'MISS', or null
     * @return WP_REST_Response
     */
    protected function addCacheStatusHeader(WP_REST_Response $response, ?string $cacheStatus): WP_REST_Response
    {
        if ($cacheStatus !== null) {
            $response->header('X-Redis-Cache-Status', $cacheStatus);
        }
        return $response;
    }
}

