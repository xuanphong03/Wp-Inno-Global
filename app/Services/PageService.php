<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Core\Exceptions\NotFoundException;

class PageService extends BaseService
{
    protected $post_type = 'page';
    private const CACHE_GROUP = 'page_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get page by ID
     *
     * @param int $id
     * @param array|null $fields Optional array of field names to filter
     * @param string|null $lang Language code for Polylang translation
     * @return array
     * @throws NotFoundException
     */
    public function getById(int $id, ?array $fields = null, ?string $lang = null): array
    {
        // Build cache key including ID, fields and lang
        $cacheKey = $this->buildCacheKey('page_id', [$id, $fields, $lang ?? 'all']);

        // Try to get cached data
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // Find the page by ID
        $post = $this->findPostOrFail($id, $this->post_type);

        // If language is specified and Polylang is active, get the translated post
        if (!empty($lang) && function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($post->ID);
            if (isset($translations[$lang]) && $translations[$lang] != $post->ID) {
                $post = get_post($translations[$lang]);
            }
        }

        $pageData = $this->formatPageData($post);

        // Filter fields if specified
        if (!empty($fields) && is_array($fields)) {
            $pageData = $this->filterFields($pageData, $fields);
        }

        // Cache the result
        wp_cache_set($cacheKey, $pageData, self::CACHE_GROUP, self::CACHE_TTL);

        // Track this cache key for the page ID (for invalidation)
        $this->trackCacheKey($id, $cacheKey);

        return $pageData;
    }

    /**
     * Format page data for response
     *
     * @param \WP_Post $post
     * @return array
     */
    private function formatPageData(\WP_Post $post): array
    {
        $data = $this->formatPostData($post);

        // Get ACF fields if available
        if (function_exists('get_fields')) {
            $acfFields = get_fields($post->ID);
            if ($acfFields && is_array($acfFields)) {
                $data['acf'] = $acfFields;
            }
        }

        // Get featured image details
        $featuredImageId = get_post_thumbnail_id($post->ID);
        if ($featuredImageId) {
            $data['featured_image'] = $this->formatImageData($featuredImageId);
        } else {
            $data['featured_image'] = false;
        }

        return $data;
    }

    /**
     * Format image attachment data using acf_get_attachment
     *
     * @param int $attachmentId
     * @return array|false
     */
    private function formatImageData(int $attachmentId)
    {
        if (!function_exists('acf_get_attachment')) {
            return false;
        }

        $attachment = acf_get_attachment($attachmentId);
        if (is_array($attachment) && isset($attachment['sizes'])) {
            unset($attachment['sizes']);
        }

        return $attachment;
    }

    /**
     * Filter data by specified fields
     *
     * @param array $data
     * @param array $fields
     * @return array
     */
    private function filterFields(array $data, array $fields): array
    {
        $filtered = [];
        foreach ($fields as $field) {
            // Check if field exists at top level
            if (isset($data[$field])) {
                $filtered[$field] = $data[$field];
            }
            // Check if field exists in ACF
            elseif (isset($data['acf'][$field])) {
                // If this is the only field or first ACF field, include 'acf' wrapper
                if (!isset($filtered['acf'])) {
                    $filtered['acf'] = [];
                }
                $filtered['acf'][$field] = $data['acf'][$field];
            }
            // Support dot notation like 'acf.home_fields'
            elseif (strpos($field, '.') !== false) {
                $parts = explode('.', $field, 2);
                if ($parts[0] === 'acf' && isset($data['acf'][$parts[1]])) {
                    if (!isset($filtered['acf'])) {
                        $filtered['acf'] = [];
                    }
                    $filtered['acf'][$parts[1]] = $data['acf'][$parts[1]];
                }
            }
        }
        return $filtered;
    }

    /**
     * Build cache key
     *
     * @param string $prefix
     * @param array $parts
     * @return string
     */
    private function buildCacheKey(string $prefix, array $parts): string
    {
        $normalizedParts = array_map(function ($part) {
            if (is_scalar($part) || $part === null) {
                return (string) $part;
            }
            return serialize($part);
        }, $parts);

        return $prefix . '_' . md5(implode('|', $normalizedParts));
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
     * Track cache key for a page ID (for invalidation)
     *
     * @param int $pageId
     * @param string $cacheKey
     * @return void
     */
    private function trackCacheKey(int $pageId, string $cacheKey): void
    {
        $trackingKey = $this->buildCacheKey('page_keys', [$pageId]);
        $keys = wp_cache_get($trackingKey, self::CACHE_GROUP);

        if ($keys === false) {
            $keys = [];
        }

        if (!in_array($cacheKey, $keys, true)) {
            $keys[] = $cacheKey;
            wp_cache_set($trackingKey, $keys, self::CACHE_GROUP, self::CACHE_TTL);
        }
    }

    /**
     * Invalidate page cache by ID
     *
     * @param int $id
     * @return void
     */
    public function invalidatePageCacheById(int $id): void
    {
        // Get all tracked cache keys for this page ID
        $trackingKey = $this->buildCacheKey('page_keys', [$id]);
        $keys = wp_cache_get($trackingKey, self::CACHE_GROUP);

        if ($keys !== false && is_array($keys) && !empty($keys)) {
            // Delete all tracked cache keys for this page
            if (function_exists('wp_cache_delete_multiple')) {
                wp_cache_delete_multiple($keys, self::CACHE_GROUP);
            } else {
                // Fallback: delete each key individually
                foreach ($keys as $key) {
                    wp_cache_delete($key, self::CACHE_GROUP);
                }
            }

            // Clear the tracking list
            wp_cache_delete($trackingKey, self::CACHE_GROUP);
        }
    }

    /**
     * Invalidate all page API cache
     *
     * @return void
     */
    public function invalidateAllPageCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }
}
