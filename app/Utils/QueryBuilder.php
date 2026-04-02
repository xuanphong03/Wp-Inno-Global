<?php

namespace App\Utils;

class QueryBuilder
{
    /**
     * Tạo mảng arguments cho WP_Query từ một WP_REST_Request
     *
     * @param array|\\WP_REST_Request $request
     * @return array
     */
    public static function build_query_args($request)
    {
        $request = (array) $request;
        $post_type = sanitize_key($request['post_type'] ?? 'post');
        $limit = (int) ($request['limit'] ?? 10);
        $page = (int) ($request['paged'] ?? 1);
        $order = sanitize_text_field($request['order'] ?? 'DESC');
        $orderby = sanitize_text_field($request['orderby'] ?? 'modified');
        $search = sanitize_text_field($request['s'] ?? '');
        $exclude = !empty($request['exclude']) ? explode(',', sanitize_text_field($request['exclude'])) : [];
        $taxonomies = isset($request['tax']) ? explode(',', sanitize_text_field($request['tax'])) : [];

        $args = [
            'post_type' => $post_type,
            'posts_per_page' => $limit,
            'paged' => $page,
            'order' => $order,
        ];

        // Orderby xử lý meta hoặc chuẩn
        $default_orderby = ['date', 'title', 'name', 'author', 'rand', 'ID', 'post__in', 'modified', 'id'];
        if (in_array($orderby, $default_orderby)) {
            $args['orderby'] = ($orderby === 'id') ? 'ID' : $orderby;
        } else {
            $args['meta_key'] = sanitize_key($orderby);
            $args['orderby'] = 'meta_value_num';
            $args['meta_query'] = [
                'relation' => 'OR',
                ['key' => 'price', 'value' => '', 'compare' => '='],
                ['key' => $args['meta_key'], 'compare' => 'EXISTS'],
                ['key' => $args['meta_key'], 'compare' => 'NOT EXISTS'],
            ];
        }

        // Tìm kiếm
        if (!empty($search)) {
            $args['s'] = $search;
        }

        // Taxonomies
        if (!empty($taxonomies)) {
            $args['tax_query'] = [];
            foreach ($taxonomies as $tax) {
                if (!empty($request[$tax])) {
                    $slugs = explode(',', sanitize_text_field($request[$tax]));
                    $args['tax_query'][] = [
                        'taxonomy' => sanitize_key($tax),
                        'field' => 'slug',
                        'terms' => array_map('sanitize_text_field', $slugs),
                    ];
                }
            }
            if (count($args['tax_query']) > 1) {
                $args['tax_query']['relation'] = 'AND';
            }
        }

        // Exclude
        if (!empty($exclude)) {
            $args['post__not_in'] = array_map('intval', $exclude);
        }

        return $args;
    }
}