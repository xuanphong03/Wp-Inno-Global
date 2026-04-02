<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Utils\QueryBuilder;

/**
 * Service cho API get-all: lấy danh sách post theo post_type với query params.
 * Response mapping: mỗi post_type có thể format khác nhau (products, awards, post...).
 */
class GetAllService extends BaseService
{
    /** Map post_type -> method format trong class này (hoặc override bằng filter) */
    private const RESPONSE_MAPPING = [
        'products' => 'formatProduct',
        'awards' => 'formatAward',
        'post' => 'formatPost2nd',
    ];

    /**
     * Danh sách theo post_type với phân trang, search, tax, order...
     *
     * @param string $postType từ URL: get-all/{post_type}
     * @param array $request query params: limit, paged, tax, s, order, orderby, exclude
     * @return array ['data' => [], 'args' => [], 'total', 'totalPages', 'page', 'limit']
     */
    public function getAll(string $postType, array $request): array
    {
        $postType = sanitize_key($postType) ?: 'post';
        $request['post_type'] = $postType;

        $args = QueryBuilder::build_query_args($request);
        $args['post_status'] = 'publish';

        if (!empty($args['s'])) {
            $args['search_columns'] = ['post_title'];
        }

        // Lọc theo ngôn ngữ (Polylang)
        if (!empty($request['lang']) && function_exists('pll_current_language')) {
            $args['lang'] = sanitize_text_field($request['lang']);
        }

        if ($postType === 'post') {
            $query = $this->runQueryWithTagIndexOrder($args);
        } else {
            $query = $this->runQueryWithIndexOrder($args);
        }

        $data = [];
        $formatter = $this->getFormatter($postType);

        $includeAcf = $this->shouldIncludeAcf($request);
        $acfFieldNames = $this->getAcfFieldNamesFromRequest($request);

        while ($query->have_posts()) {
            $query->the_post();
            $post = get_post();
            $item = $formatter($post);
            $item['taxonomies'] = $this->getPostTaxonomiesData($post);
            if ($includeAcf) {
                $item['acf'] = $this->getPostAcfData($post->ID, $acfFieldNames);
            }
            $data[] = $item;
        }
        wp_reset_postdata();

        $page = (int) ($request['paged'] ?? 1);
        $limit = (int) ($request['limit'] ?? 10);
        $totalPages = (int) $query->max_num_pages;

        return [
            'success' => true,
            'total' => (int) $query->found_posts,
            'totalPages' => $totalPages,
            'page' => $page,
            'limit' => $limit,
            'hasMore' => $page < $totalPages,
            'hasNextPage' => $page < $totalPages,
            'hasPrevPage' => $page > 1,
            'nextPage' => $page < $totalPages ? $page + 1 : null,
            'prevPage' => $page > 1 ? $page - 1 : null,
            'data' => $data,
            'args' => $args,
        ];
    }

    /**
     * Chạy WP_Query với sắp xếp đặc biệt: posts có ACF field "index" → sắp theo index giảm dần;
     * posts không có index → sắp theo thời gian (post_date DESC).
     */
    private function runQueryWithIndexOrder(array $args): \WP_Query
    {
        $filter = function (array $clauses, \WP_Query $q) {
            global $wpdb;

            $alias = 'mt_index';
            $join = " LEFT JOIN {$wpdb->postmeta} AS {$alias} ON {$alias}.post_id = {$wpdb->posts}.ID AND {$alias}.meta_key = 'index' ";

            $clauses['join'] .= $join;

            // 1. Posts có index trước (has_index=1), không có index sau (has_index=0)
            // 2. Trong nhóm có index: sắp theo index giảm dần
            // 3. Trong nhóm không có index: sắp theo post_date giảm dần
            $clauses['orderby'] = "
                (CASE WHEN {$alias}.meta_value IS NOT NULL AND TRIM({$alias}.meta_value) != '' THEN 1 ELSE 0 END) DESC,
                CAST(COALESCE(NULLIF(TRIM({$alias}.meta_value), ''), '0') AS UNSIGNED) DESC,
                {$wpdb->posts}.post_date DESC
            ";

            return $clauses;
        };

        add_filter('posts_clauses', $filter, 10, 2);
        $query = new \WP_Query($args);
        remove_filter('posts_clauses', $filter, 10);

        return $query;
    }

    /**
     * Chạy WP_Query với sắp xếp: posts có tag (post_tag) lên đầu, trong đó tag có ACF "index"
     * thì sắp theo index giảm dần; posts không có tag sắp theo post_date DESC.
     */
    private function runQueryWithTagIndexOrder(array $args): \WP_Query
    {
        $filter = function (array $clauses, \WP_Query $q) {
            global $wpdb;

            $clauses['join'] .= " LEFT JOIN (
                SELECT tr.object_id,
                       MAX(CASE
                           WHEN tm.meta_value IS NOT NULL AND TRIM(tm.meta_value) != ''
                           THEN CAST(tm.meta_value AS UNSIGNED)
                           ELSE NULL
                       END) AS max_tag_index,
                       1 AS has_tag
                FROM {$wpdb->term_relationships} tr
                INNER JOIN {$wpdb->term_taxonomy} tt
                    ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'tags'
                LEFT JOIN {$wpdb->termmeta} tm
                    ON tm.term_id = tt.term_id AND tm.meta_key = 'index'
                GROUP BY tr.object_id
            ) AS tag_idx ON tag_idx.object_id = {$wpdb->posts}.ID";

            $clauses['orderby'] = "
                (CASE WHEN tag_idx.has_tag IS NOT NULL THEN 1 ELSE 0 END) DESC,
                (CASE WHEN tag_idx.max_tag_index IS NOT NULL THEN 1 ELSE 0 END) DESC,
                COALESCE(tag_idx.max_tag_index, 0) DESC,
                {$wpdb->posts}.post_date DESC
            ";

            return $clauses;
        };

        add_filter('posts_clauses', $filter, 10, 2);
        $query = new \WP_Query($args);
        remove_filter('posts_clauses', $filter, 10);

        return $query;
    }

    /**
     * Có cần thêm ACF vào response không (params: acf=1 hoặc with_acf=1 hoặc fields=...).
     */
    private function shouldIncludeAcf(array $request): bool
    {
        if (filter_var($request['acf'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }
        if (filter_var($request['with_acf'] ?? null, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }
        $fieldsParam = $request['fields'] ?? '';
        if (is_string($fieldsParam) && $fieldsParam !== '') {
            return true;
        }
        return false;
    }

    /**
     * Lấy danh sách tên field ACF từ param fields (comma-separated). Rỗng = tất cả fields.
     *
     * @return array<int, string>
     */
    private function getAcfFieldNamesFromRequest(array $request): array
    {
        $fieldsParam = $request['fields'] ?? '';
        if (!is_string($fieldsParam) || $fieldsParam === '') {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $fieldsParam))));
    }

    /**
     * Lấy dữ liệu ACF của post. Nếu $fieldNames không rỗng thì chỉ trả về các field đó.
     *
     * @param int $postId
     * @param array<int, string> $fieldNames
     * @return array<string, mixed>
     */
    protected function getPostAcfData(int $postId, array $fieldNames = []): array
    {
        if (!function_exists('get_fields')) {
            return [];
        }
        $acfFields = get_fields($postId);
        if (!$acfFields || !is_array($acfFields)) {
            return [];
        }
        if (!empty($fieldNames)) {
            $acfFields = array_intersect_key($acfFields, array_flip($fieldNames));
        }
        return $acfFields;
    }

    /**
     * Lấy taxonomies của post (tất cả taxonomy gắn với post_type đó) và terms của post.
     * Trả về dạng: [ 'category' => [ ['id'=>1,'name'=>'...','slug'=>'...'], ... ], 'post_tag' => [...] ]
     *
     * @param \WP_Post $post
     * @return array<string, array>
     */
    protected function getPostTaxonomiesData(\WP_Post $post): array
    {
        $taxonomies = get_object_taxonomies($post->post_type, 'objects');
        $result = [];

        foreach ($taxonomies as $tax) {
            $terms = $this->getPostTerms($post->ID, $tax->name, ['id', 'name', 'slug', 'description']);
            $result[$tax->name] = $terms;
        }

        return $result;
    }

    /**
     * Lấy callable format theo post_type (từ mapping hoặc filter).
     */
    private function getFormatter(string $postType): callable
    {
        $method = self::RESPONSE_MAPPING[$postType] ?? null;

        if ($method && method_exists($this, $method)) {
            return [$this, $method];
        }

        return function (\WP_Post $post) {
            return $this->formatPostData($post);
        };
    }

    /**
     * Format cho products. Tùy chỉnh theo ACF/field của bạn.
     */
    protected function formatProduct(\WP_Post $post): array
    {
        $base = $this->formatPostData($post);
        // Thêm field riêng cho product nếu cần (ACF, meta...)
        return $base;
    }

    /**
     * Format cho awards.
     */
    protected function formatAward(\WP_Post $post): array
    {
        $base = $this->formatPostData($post);
        return $base;
    }

    /**
     * Format cho post (phiên bản 2).
     */
    protected function formatPost2nd(\WP_Post $post): array
    {
        return $this->formatPostData($post);
    }
}
