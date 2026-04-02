<?php

namespace App\Utils;

class Utils
{
    public static function is_valid_json($string)
    {
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }
}