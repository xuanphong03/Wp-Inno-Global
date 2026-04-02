<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Core\Exceptions\NotFoundException;

class BlogService extends BaseService
{
    protected $post_type = 'post';
    private const CACHE_GROUP = 'blog_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get all blogs with pagination
     *
     * @param array $request
     * @return array
     */
    public function getAll(array $request)
    {
        // Build cache key from request parameters
        $cacheKey = 'blog_all_' . md5(serialize($request));
        // Try to get cached data
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $args = $this->buildQueryArgs($request);
        $args['post_type'] = $this->post_type;
        $args['post_status'] = 'publish';

        $query = new \WP_Query($args);

        $items = [];
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                global $post;
                $items[] = $this->formatBlogData($post);
            }
            wp_reset_postdata();
        }

        $result = [
            'items' => $items,
            'meta' => $this->getPaginationMeta($query, $args)
        ];

        // Cache the result
        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get blog by slug
     *
     * @param string $slug
     * @param string|null $lang Language code for Polylang translation
     * @return array
     * @throws NotFoundException
     */
    public function getBySlug(string $slug, ?string $lang = null): array
    {
        $cacheKey = $this->buildCacheKey('blog_slug', [$slug, $lang ?? 'all']);
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // Find the post by slug
        $post = $this->findPostBySlugOrFail($slug, $this->post_type);

        // If language is specified and Polylang is active, get the translated post
        if (!empty($lang) && function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($post->ID);
            if (isset($translations[$lang]) && $translations[$lang] != $post->ID) {
                $post = get_post($translations[$lang]);
            }
        }

        $blogData = $this->formatBlogData($post, true);

        // Cache the result
        wp_cache_set($cacheKey, $blogData, self::CACHE_GROUP, self::CACHE_TTL);

        return $blogData;
    }

    /**
     * Get all blog categories
     *
     * @param array $request
     * @return array
     */
    public function getCategories(array $request = []): array
    {
        // Build cache key from request parameters
        $cacheKey = 'blog_categories_' . md5(serialize($request));
        // Try to get cached data
        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // Build query args
        $args = [
            'taxonomy' => 'category',
            'hide_empty' => isset($request['hide_empty']) ? (bool) $request['hide_empty'] : false,
            'orderby' => sanitize_text_field($request['orderby'] ?? 'name'),
            'order' => strtoupper(sanitize_text_field($request['order'] ?? 'ASC')),
        ];

        // Handle parent filter
        if (isset($request['parent'])) {
            $args['parent'] = (int) $request['parent'];
        }

        // Handle search
        if (!empty($request['search'])) {
            $args['search'] = sanitize_text_field($request['search']);
        }

        // Handle include/exclude
        if (!empty($request['include'])) {
            $args['include'] = array_map('intval', explode(',', $request['include']));
        }
        if (!empty($request['exclude'])) {
            $args['exclude'] = array_map('intval', explode(',', $request['exclude']));
        }

        // Handle language filter (for Polylang)
        if (!empty($request['lang'])) {
            $args['lang'] = sanitize_text_field($request['lang']);
        }

        // Get terms
        $terms = get_terms($args);

        if (is_wp_error($terms)) {
            return [];
        }

        // Format terms
        $items = [];
        foreach ($terms as $term) {
            $items[] = [
                'id' => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
                'description' => $term->description,
                'count' => $term->count,
                'parent' => $term->parent,
            ];
        }

        $result = ['items' => $items];

        // Cache the result
        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Build query arguments from request
     *
     * @param array $request
     * @return array
     */
    private function buildQueryArgs(array $request): array
    {
        $args = [
            'posts_per_page' => (int) ($request['per_page'] ?? $request['perPage'] ?? 10),
            'paged' => (int) ($request['page'] ?? 1),
            'orderby' => sanitize_text_field($request['orderby'] ?? 'date'),
            'order' => strtoupper(sanitize_text_field($request['order'] ?? 'DESC')),
        ];

        // Handle search
        if (!empty($request['search'])) {
            $args['s'] = sanitize_text_field($request['search']);
        }

        // Handle category filter
        if (!empty($request['category'])) {
            $category = sanitize_text_field($request['category']);
            if (is_numeric($category)) {
                $args['cat'] = (int) $category;
            } else {
                $args['category_name'] = $category;
            }
        }

        // Handle tag filter
        if (!empty($request['tag'])) {
            $tag = sanitize_text_field($request['tag']);
            if (is_numeric($tag)) {
                $args['tag_id'] = (int) $tag;
            } else {
                $args['tag'] = $tag;
            }
        }

        // Handle language filter (for Polylang)
        if (!empty($request['lang'])) {
            $args['lang'] = sanitize_text_field($request['lang']);
        }

        return $args;
    }

    public function get_full_content($post_id)
    {
        $post = get_post($post_id);
        if (!$post) return '';
        return apply_filters('the_content', $post->post_content);
    }

    /**
     * Format blog data for response
     *
     * @param \WP_Post $post
     * @param bool $includeFullDetails Include full ACF fields and taxonomies
     * @return array
     */
    private function formatBlogData(\WP_Post $post, bool $includeFullDetails = false): array
    {
        $data = $this->formatPostData($post);

        // Remove content from list view
        if (!$includeFullDetails) {
            unset($data['content']);
        } else {
            $data['content'] = $this->get_full_content($post->ID);
        }

        // Get ACF fields if available
        if (function_exists('get_fields')) {
            $acfFields = get_fields($post->ID);
            if ($acfFields && is_array($acfFields)) {
                $data['acf'] = $acfFields;
            }
        }

        // Get taxonomies
        $taxonomies = [
            'category' => $this->getPostTerms($post->ID, 'category', ['id', 'name', 'slug', 'description']),
            'post_tag' => $this->getPostTerms($post->ID, 'post_tag', ['id', 'name', 'slug', 'description']),
        ];

        $data['taxonomies'] = $taxonomies;

        // If not full details, return simplified version for list
        if (!$includeFullDetails) {
            return $data;
        }

        // For full details, include all post meta (excluding private keys)
        $postMeta = get_post_meta($post->ID);
        if (!empty($postMeta)) {
            $flattenedMeta = [];
            foreach ($postMeta as $key => $value) {
                // Skip private meta keys (starting with _)
                if (strpos($key, '_') === 0) {
                    continue;
                }

                if (is_array($value) && count($value) === 1) {
                    $flattenedMeta[$key] = maybe_unserialize($value[0]);
                } else {
                    $flattenedMeta[$key] = array_map('maybe_unserialize', $value);
                }
            }
            if (!empty($flattenedMeta)) {
                $data['meta'] = $flattenedMeta;
            }
        }

        return $data;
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
     * Invalidate blog cache by slug
     *
     * @param string $slug
     * @return void
     */
    public function invalidateBlogCacheBySlug(string $slug): void
    {
        $cacheKey = $this->buildCacheKey('blog_slug', [$slug]);
        wp_cache_delete($cacheKey, self::CACHE_GROUP);
    }

    /**
     * Invalidate all blog API cache
     *
     * @return void
     */
    public function invalidateAllBlogCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }

    /**
     * Invalidate blog cache by post ID
     *
     * @param int $postId
     * @return void
     */
    public function invalidateBlogCacheByPostId(int $postId): void
    {
        $post = get_post($postId);
        if (!$post || $post->post_type !== $this->post_type) {
            return;
        }

        $this->invalidateBlogCacheBySlug($post->post_name);
        $this->invalidateAllBlogCache(); // Also invalidate list cache
    }
}
