<?php

namespace App\Core\Validation;

class Rules
{
    /**
     * Check if value is required (not empty)
     *
     * @param mixed $value
     * @return bool
     */
    public static function required($value): bool
    {
        if (is_null($value)) {
            return true;
        }

        if (is_string($value)) {
            return trim($value) === '';
        }

        if (is_array($value)) {
            return empty($value);
        }

        return false;
    }

    /**
     * Check if value is valid email
     *
     * @param mixed $value
     * @return bool
     */
    public static function email($value): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        return filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Check if string length is at least min
     *
     * @param mixed $value
     * @param int $min
     * @return bool
     */
    public static function min($value, int $min): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        if (is_string($value)) {
            return mb_strlen($value) >= $min;
        }

        if (is_numeric($value)) {
            return $value >= $min;
        }

        return false;
    }

    /**
     * Check if string length is at most max
     *
     * @param mixed $value
     * @param int $max
     * @return bool
     */
    public static function max($value, int $max): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        if (is_string($value)) {
            return mb_strlen($value) <= $max;
        }

        if (is_numeric($value)) {
            return $value <= $max;
        }

        return false;
    }

    /**
     * Check if value is numeric
     *
     * @param mixed $value
     * @return bool
     */
    public static function numeric($value): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        return is_numeric($value);
    }

    /**
     * Check if value is integer
     *
     * @param mixed $value
     * @return bool
     */
    public static function integer($value): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }

    /**
     * Check if value is in allowed array
     *
     * @param mixed $value
     * @param array $allowed
     * @return bool
     */
    public static function in($value, array $allowed): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        return in_array($value, $allowed);
    }

    /**
     * Check if value is valid date
     *
     * @param mixed $value
     * @return bool
     */
    public static function date($value): bool
    {
        if (empty($value)) {
            return true; // Use required rule separately
        }

        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }
}

