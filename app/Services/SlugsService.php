<?php

namespace App\Services;

use App\Core\Base\BaseService;

/**
 * Service lấy danh sách slug của post type (chỉ post_status = publish).
 */
class SlugsService extends BaseService
{
    /**
     * Lấy mảng slug của các post thuộc post_type.
     *
     * @param string $postType post_type (post, page, products, ...)
     * @param array $params lang (tùy chọn, cho Polylang), limit (mặc định -1 = tất cả)
     * @return array Danh sách slug (post_name)
     */
    public function getSlugs(string $postType, array $params = []): array
    {
        $postType = sanitize_key($postType) ?: 'post';
        $limit = isset($params['limit']) ? (int) $params['limit'] : -1;

        $args = [
            'post_type'      => $postType,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];

        if (!empty($params['lang']) && function_exists('pll_current_language')) {
            $args['lang'] = sanitize_text_field($params['lang']);
        }

        $query = new \WP_Query($args);
        $slugs = [];

        foreach ($query->posts as $postId) {
            $post = get_post($postId);
            if ($post && !empty($post->post_name)) {
                $slugs[] = $post->post_name;
            }
        }

        wp_reset_postdata();

        return $slugs;
    }
}
