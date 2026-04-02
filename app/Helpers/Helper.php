<?php

namespace App\Helpers;

class Helper
{
    public static function format_response($data, $status = 200)
    {
        return new \WP_REST_Response(['data' => $data], $status);
    }
}