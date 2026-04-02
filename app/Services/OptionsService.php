<?php

namespace App\Services;

/**
 * Options Service - Handle ACF options fields
 */
class OptionsService
{
    private const CACHE_GROUP = 'options_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get ACF options fields
     *
     * @param array $fields Array of field names to retrieve (optional)
     * @param string|null $lang Language code for Polylang options
     * @return array
     */
    public function getOptions($fields = null, ?string $lang = null)
    {
        // Check if ACF is available
        if (!function_exists('get_field')) {
            return [];
        }

        // Build cache key from fields and lang
        $cacheKey = $this->buildCacheKey($fields, $lang);

        // Try to get cached data
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // If no fields specified, get all ACF options
        if (empty($fields)) {
            $result = $this->getAllOptions($lang);
        } else {
            // Get each field using get_field
            $result = [];
            foreach ($fields as $fieldName) {
                $fieldName = trim($fieldName);
                if (!empty($fieldName)) {
                    // Use get_field with 'option' context
                    // For Polylang, we can use language-specific options if configured
                    $value = $this->getOptionField($fieldName, $lang);

                    // Always include the field in result
                    $result[$fieldName] = ($value === false || $value === null) ? null : $value;
                }
            }
        }

        // Cache the result
        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get a single option field with language support
     *
     * @param string $fieldName
     * @param string|null $lang
     * @return mixed
     */
    private function getOptionField(string $fieldName, ?string $lang = null)
    {
        // 1. Try language-specific option first (option-vi, option-en, etc.)
        //    Used when ACF Options Pages are set up per language (Polylang)
        if (!empty($lang)) {
            $langValue = get_field($fieldName, 'option-' . $lang);
            if ($langValue !== null && $langValue !== false) {
                return $langValue;
            }
        }

        // 2. Fallback to standard ACF Options page ('option')
        //    Standard ACF Options stores data under 'option', not 'option-vi'
        $value = get_field($fieldName, 'option');
        if ($value !== null && $value !== false) {
            return $value;
        }

        return null;
    }

    /**
     * Get all ACF options
     *
     * @param string|null $lang Language code
     * @return array
     */
    private function getAllOptions(?string $lang = null)
    {
        if (!function_exists('get_fields')) {
            return [];
        }

        // 1. Try language-specific options first (option-vi, option-en)
        if (!empty($lang)) {
            $allFields = get_fields('option-' . $lang);
            if ($allFields && is_array($allFields)) {
                return $allFields;
            }
        }

        // 2. Fallback to standard ACF Options ('option')
        $allFields = get_fields('option');
        if (!$allFields || !is_array($allFields)) {
            return [];
        }

        return $allFields;
    }

    /**
     * Build cache key from fields
     *
     * @param array|null $fields
     * @param string|null $lang
     * @return string
     */
    private function buildCacheKey($fields, ?string $lang = null): string
    {
        $keyParts = [];

        if (!empty($lang)) {
            $keyParts[] = 'lang_' . $lang;
        }

        if (!empty($fields) && is_array($fields)) {
            // Sort fields to ensure consistent cache key
            sort($fields);
            $keyParts[] = 'fields_' . md5(implode(',', $fields));
        } else {
            $keyParts[] = 'all';
        }

        return 'options_' . md5(implode('|', $keyParts));
    }

    /**
     * Get cache status from last operation
     *
     * @return string|null 'HIT', 'MISS', or null if no cache operation performed
     */
    public function getCacheStatus(): ?string
    {
        return $this->lastCacheStatus;
    }

    /**
     * Invalidate all options API cache
     *
     * @return void
     */
    public function invalidateAllOptionsCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }
}