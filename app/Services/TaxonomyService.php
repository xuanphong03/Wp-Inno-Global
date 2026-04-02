<?php

namespace App\Services;

use App\Core\Base\BaseService;

/**
 * Taxonomy Service - Handle taxonomy and term operations
 */
class TaxonomyService extends BaseService
{
    private const CACHE_GROUP = 'taxonomy_api';
    private const CACHE_TTL = 3600;

    /**
     * Track cache status for the last operation
     * @var string|null 'HIT' or 'MISS'
     */
    private $lastCacheStatus = null;

    /**
     * Get all registered public taxonomies
     *
     * @return array
     */
    public function getAllTaxonomies(): array
    {
        $cacheKey = 'all_taxonomies';

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $taxonomies = get_taxonomies([
            'public' => true,
        ], 'objects');

        $result = [];
        foreach ($taxonomies as $taxonomy) {
            $result[] = [
                'name' => $taxonomy->name,
                'label' => $taxonomy->label,
                'hierarchical' => $taxonomy->hierarchical,
                'rest_base' => $taxonomy->rest_base,
                'supports' => [
                    'hierarchical' => $taxonomy->hierarchical,
                ],
            ];
        }

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get terms for a specific taxonomy
     *
     * @param string $taxonomy Taxonomy name (e.g., 'category', 'post_tag')
     * @param array $args Additional arguments (hide_empty, limit, etc.)
     * @return array
     */
    public function getTerms(string $taxonomy, array $args = []): array
    {
        // Build cache key from taxonomy and args
        $cacheKey = $this->buildCacheKey('terms_' . $taxonomy, [$args]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        // Validate taxonomy
        if (!taxonomy_exists($taxonomy)) {
            return [
                'items' => [],
                'meta' => [
                    'taxonomy' => $taxonomy,
                    'total' => 0,
                ],
            ];
        }

        // Build query args
        $queryArgs = [
            'taxonomy' => $taxonomy,
            'hide_empty' => $args['hide_empty'] ?? false,
            'number' => $args['limit'] ?? 100,
            'offset' => $args['offset'] ?? 0,
            'orderby' => $args['orderby'] ?? 'name',
            'order' => $args['order'] ?? 'ASC',
        ];

        // Handle language filter for Polylang
        $lang = $args['lang'] ?? null;
        if (!empty($lang) && function_exists('pll_get_term_translations')) {
            $queryArgs['lang'] = $lang;
        }

        // Handle parent parameter
        if (isset($args['parent'])) {
            $queryArgs['parent'] = $args['parent'];
        }

        $query = new \WP_Term_Query($queryArgs);

        $terms = $query->get_terms();

        $items = [];
        if (!empty($terms)) {
            foreach ($terms as $term) {
                $items[] = $this->formatTermData($term, $taxonomy, $lang);
            }
        }

        $result = [
            'items' => $items,
            'meta' => [
                'taxonomy' => $taxonomy,
                'total' => $query->found_posts,
                'count' => count($terms),
            ],
        ];

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get all terms for a taxonomy with pagination, limit, and ACF support
     * Tương tự như getAllService nhưng cho taxonomy terms
     *
     * @param string $taxonomy Taxonomy name (e.g., 'category', 'product_cat')
     * @param array $request Query params: limit, paged, hide_empty, order, orderby, parent, lang, acf, fields
     * @return array ['success' => true, 'data' => [], 'total', 'totalPages', 'page', 'limit', 'hasMore', ...]
     */
    public function getAllTerms(string $taxonomy, array $request): array
    {
        $taxonomy = sanitize_key($taxonomy);

        // Validate taxonomy
        if (!taxonomy_exists($taxonomy)) {
            return [
                'success' => false,
                'message' => "Taxonomy '{$taxonomy}' does not exist",
                'data' => [],
                'total' => 0,
                'totalPages' => 0,
                'page' => 1,
                'limit' => 10,
            ];
        }

        $limit = (int) ($request['limit'] ?? 10);
        $page = (int) ($request['paged'] ?? 1);
        $hideEmpty = filter_var($request['hide_empty'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $orderby = sanitize_text_field($request['orderby'] ?? 'name');
        $order = strtoupper(sanitize_text_field($request['order'] ?? 'ASC'));
        $parent = isset($request['parent']) ? (int) $request['parent'] : null;
        $lang = $request['lang'] ?? null;

        // Tính offset từ page và limit
        $offset = ($page - 1) * $limit;

        // Build query args
        $queryArgs = [
            'taxonomy' => $taxonomy,
            'hide_empty' => $hideEmpty,
            'number' => $limit,
            'offset' => $offset,
            'orderby' => $orderby,
            'order' => $order,
            'count' => true, // Cần để tính total
        ];

        // Handle language filter for Polylang
        if (!empty($lang) && function_exists('pll_get_term_translations')) {
            $queryArgs['lang'] = $lang;
        }

        // Handle parent parameter
        if ($parent !== null) {
            $queryArgs['parent'] = $parent;
        }

        // Sắp xếp: terms có ACF index → theo index giảm dần; terms không có index → theo term_id (mới hơn trước)
        // Fetch tất cả terms rồi sort trong PHP (tránh lỗi SQL filter)
        $queryArgs['number'] = 0;
        $queryArgs['offset'] = 0;
        unset($queryArgs['count']);

        $query = new \WP_Term_Query($queryArgs);
        $allTerms = $query->get_terms();

        if (is_wp_error($allTerms) || !is_array($allTerms)) {
            $allTerms = [];
        }

        $allTerms = $this->sortTermsByIndex($allTerms);
        $totalTerms = count($allTerms);
        $terms = array_slice($allTerms, $offset, $limit);

        // Format terms với ACF support
        $includeAcf = filter_var($request['acf'] ?? null, FILTER_VALIDATE_BOOLEAN)
            || filter_var($request['with_acf'] ?? null, FILTER_VALIDATE_BOOLEAN);
        $fieldsParam = $request['fields'] ?? '';
        $acfFieldNames = [];
        if (is_string($fieldsParam) && $fieldsParam !== '') {
            $acfFieldNames = array_values(array_filter(array_map('trim', explode(',', $fieldsParam))));
        }
        $includeAcf = $includeAcf || !empty($acfFieldNames);

        $data = [];
        $index = 0;
        foreach ($terms as $term) {
            $item = $this->formatTermData($term, $taxonomy, $lang);
            $item['index'] = $index; // Thêm index để FE dùng cho animation delay

            // Add ACF fields if requested
            if ($includeAcf && function_exists('get_fields')) {
                $acfContext = $term->taxonomy . '_' . $term->term_id;
                $acfFields = get_fields($acfContext);
                if ($acfFields && is_array($acfFields)) {
                    if (!empty($acfFieldNames)) {
                        $acfFields = array_intersect_key($acfFields, array_flip($acfFieldNames));
                    }
                    $item['acf'] = $acfFields;
                } else {
                    $item['acf'] = [];
                }
            }

            $data[] = $item;
            $index++;
        }

        $totalPages = $limit > 0 ? (int) ceil($totalTerms / $limit) : 0;

        return [
            'success' => true,
            'total' => $totalTerms,
            'totalPages' => $totalPages,
            'page' => $page,
            'limit' => $limit,
            'hasMore' => $page < $totalPages,
            'hasNextPage' => $page < $totalPages,
            'hasPrevPage' => $page > 1,
            'nextPage' => $page < $totalPages ? $page + 1 : null,
            'prevPage' => $page > 1 ? $page - 1 : null,
            'data' => $data,
        ];
    }

    /**
     * Sắp xếp terms: có ACF field index → theo index giảm dần; không có index → theo term_id giảm dần.
     *
     * @param \WP_Term[] $terms
     * @return \WP_Term[]
     */
    private function sortTermsByIndex(array $terms): array
    {
        if (empty($terms)) {
            return [];
        }

        $getIndex = function (\WP_Term $term): int {
            if (!function_exists('get_fields')) {
                return -1;
            }
            $acfContext = $term->taxonomy . '_' . $term->term_id;
            $acfFields = get_fields($acfContext);
            if (!$acfFields || !is_array($acfFields) || !isset($acfFields['index'])) {
                return -1; // Không có ACF index → xếp sau
            }
            $val = $acfFields['index'];
            if ($val === '' || $val === null) {
                return -1;
            }
            return (int) $val;
        };

        usort($terms, function (\WP_Term $a, \WP_Term $b) use ($getIndex): int {
            $indexA = $getIndex($a);
            $indexB = $getIndex($b);

            $hasA = $indexA >= 0;
            $hasB = $indexB >= 0;

            // Cả hai có index: so sánh index giảm dần
            if ($hasA && $hasB) {
                return $indexB <=> $indexA;
            }
            // Chỉ A có index: A trước
            if ($hasA) {
                return -1;
            }
            // Chỉ B có index: B trước
            if ($hasB) {
                return 1;
            }
            // Cả hai không có index: theo term_id giảm dần
            return $b->term_id <=> $a->term_id;
        });

        return $terms;
    }

    /**
     * Get a single term by ID
     *
     * @param int $termId
     * @param string $taxonomy
     * @param string|null $lang
     * @return array|null
     */
    public function getTermById(int $termId, string $taxonomy, ?string $lang = null): ?array
    {
        $cacheKey = $this->buildCacheKey('term_id', [$termId, $taxonomy, $lang]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $term = get_term($termId, $taxonomy);

        if (is_wp_error($term) || empty($term)) {
            return null;
        }

        $result = $this->formatTermData($term, $taxonomy, $lang);

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Get a single term by slug
     *
     * @param string $slug
     * @param string $taxonomy
     * @param string|null $lang
     * @return array|null
     */
    public function getTermBySlug(string $slug, string $taxonomy, ?string $lang = null): ?array
    {
        $cacheKey = $this->buildCacheKey('term_slug', [$slug, $taxonomy, $lang]);

        $cached = wp_cache_get($cacheKey, self::CACHE_GROUP);
        if ($cached !== false) {
            $this->lastCacheStatus = 'HIT';
            return $cached;
        }

        $this->lastCacheStatus = 'MISS';

        $term = get_term_by('slug', $slug, $taxonomy);

        if (is_wp_error($term) || empty($term)) {
            return null;
        }

        $result = $this->formatTermData($term, $taxonomy, $lang);

        wp_cache_set($cacheKey, $result, self::CACHE_GROUP, self::CACHE_TTL);

        return $result;
    }

    /**
     * Chi tiết 1 term theo slug (tìm trong mọi taxonomy public). Params: lang, acf=1, fields=...
     * Nếu có param taxonomy thì chỉ tìm trong taxonomy đó.
     *
     * @param string $slug Slug của term
     * @param array $request Query params: lang, taxonomy (tùy chọn), acf, with_acf, fields
     * @return array|null Term data + optional acf, null nếu không tìm thấy
     */
    public function getTermDetailBySlug(string $slug, array $request = []): ?array
    {
        $slug = sanitize_title($slug);
        if ($slug === '') {
            return null;
        }

        $taxonomies = !empty($request['taxonomy'])
            ? [sanitize_key($request['taxonomy'])]
            : array_values(get_taxonomies(['public' => true], 'names'));

        foreach ($taxonomies as $tax) {
            if (!taxonomy_exists($tax)) {
                continue;
            }
            $term = get_term_by('slug', $slug, $tax);
            if ($term && !is_wp_error($term)) {
                return $this->getTermDetail($tax, $slug, $request);
            }
        }

        return null;
    }

    /**
     * Chi tiết 1 term theo slug hoặc id, có thể kèm ACF (params: acf=1, fields=...).
     *
     * @param string $taxonomy Tên taxonomy (category, product_cat, ...)
     * @param string $termSlugOrId Slug hoặc ID của term
     * @param array $request Query params: lang, acf, with_acf, fields
     * @return array|null Term data + optional acf, null nếu không tìm thấy
     */
    public function getTermDetail(string $taxonomy, string $termSlugOrId, array $request = []): ?array
    {
        $taxonomy = sanitize_key($taxonomy);
        if (!taxonomy_exists($taxonomy)) {
            return null;
        }

        $term = is_numeric($termSlugOrId)
            ? get_term((int) $termSlugOrId, $taxonomy)
            : get_term_by('slug', $termSlugOrId, $taxonomy);

        if (is_wp_error($term) || empty($term)) {
            return null;
        }

        $lang = $request['lang'] ?? null;
        $data = $this->formatTermData($term, $taxonomy, $lang);

        $includeAcf = filter_var($request['acf'] ?? null, FILTER_VALIDATE_BOOLEAN)
            || filter_var($request['with_acf'] ?? null, FILTER_VALIDATE_BOOLEAN);
        $fieldsParam = $request['fields'] ?? '';
        $acfFieldNames = [];
        if (is_string($fieldsParam) && $fieldsParam !== '') {
            $acfFieldNames = array_values(array_filter(array_map('trim', explode(',', $fieldsParam))));
        }
        $includeAcf = $includeAcf || !empty($acfFieldNames);

        if ($includeAcf && function_exists('get_fields')) {
            $acfContext = $term->taxonomy . '_' . $term->term_id;
            $acfFields = get_fields($acfContext);
            if ($acfFields && is_array($acfFields)) {
                if (!empty($acfFieldNames)) {
                    $acfFields = array_intersect_key($acfFields, array_flip($acfFieldNames));
                }
                $data['acf'] = $acfFields;
            } else {
                $data['acf'] = [];
            }
        }

        return $data;
    }

    /**
     * Format term data for API response
     *
     * @param \WP_Term $term
     * @param string $taxonomy
     * @param string|null $lang
     * @return array
     */
    private function formatTermData(\WP_Term $term, string $taxonomy, ?string $lang = null): array
    {
        // Get Polylang translations if available
        $translations = [];
        if (function_exists('pll_get_term_translations')) {
            $pllTranslations = pll_get_term_translations($term->term_id);
            foreach ($pllTranslations as $code => $translatedTermId) {
                if ($translatedTermId != $term->term_id) {
                    $translatedTerm = get_term($translatedTermId, $taxonomy);
                    if ($translatedTerm && !is_wp_error($translatedTerm)) {
                        $translations[$code] = [
                            'id' => $translatedTermId,
                            'slug' => $translatedTerm->slug,
                            'name' => $translatedTerm->name,
                        ];
                    }
                }
            }
        }

        return [
            'id' => $term->term_id,
            'name' => $term->name,
            'slug' => $term->slug,
            'taxonomy' => $term->taxonomy,
            'description' => $term->description,
            'count' => $term->count,
            'parent' => $term->parent ?: null,
            'link' => get_term_link($term),
            'translations' => $translations,
        ];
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
     * Invalidate all taxonomy API cache
     *
     * @return void
     */
    public function invalidateAllCache(): void
    {
        wp_cache_flush_group(self::CACHE_GROUP);
    }
}
