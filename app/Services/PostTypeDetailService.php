<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Core\Exceptions\NotFoundException;

/**
 * Service cho API chi tiết 1 post theo slug: taxonomies + ACF (params).
 * Hỗ trợ lang (Polylang) nếu truyền request['lang'].
 * post_type tùy chọn (nếu null thì tìm trong mọi post type public).
 */
class PostTypeDetailService extends BaseService
{
    /**
     * Chi tiết 1 post theo slug.
     *
     * @param string $slug
     * @param string|null $postType Nếu null, tìm trong tất cả post type public
     * @param array $request acf, with_acf, fields
     * @return array
     * @throws NotFoundException
     */
    public function getBySlug(string $slug, ?string $postType, array $request): array
    {
        $lang = isset($request['lang']) ? sanitize_text_field($request['lang']) : null;
        $post = $this->findPostBySlug($slug, $postType, $lang);
        return $this->buildDetailResponse($post, $request);
    }

    /**
     * Tìm post theo slug. Nếu postType cho trước thì tìm trong type đó; không thì tìm trong mọi public type.
     *
     * @throws NotFoundException
     */
    private function findPostBySlug(string $slug, ?string $postType, ?string $lang = null): \WP_Post
    {
        if (!empty($postType)) {
            $post = $this->findPostBySlugOrFail($slug, sanitize_key($postType));
            return $this->applyPolylangTranslation($post, $lang);
        }

        $types = get_post_types(['public' => true], 'names');
        foreach ($types as $type) {
            $post = get_page_by_path($slug, OBJECT, $type);
            if ($post) {
                return $this->applyPolylangTranslation($post, $lang);
            }
        }

        throw new NotFoundException("Post with slug '{$slug}' not found");
    }

    private function applyPolylangTranslation(\WP_Post $post, ?string $lang = null): \WP_Post
    {
        if (empty($lang) || !function_exists('pll_get_post_translations')) {
            return $post;
        }

        $translations = pll_get_post_translations($post->ID);
        if (is_array($translations) && isset($translations[$lang])) {
            $translatedId = (int) $translations[$lang];
            if ($translatedId > 0 && $translatedId !== (int) $post->ID) {
                $translated = get_post($translatedId);
                if ($translated instanceof \WP_Post) {
                    return $translated;
                }
            }
        }

        return $post;
    }

    /**
     * Build response: base post + taxonomies + ACF (nếu request yêu cầu).
     */
    private function buildDetailResponse(\WP_Post $post, array $request): array
    {
        $data = $this->formatPostData($post);
        $data['taxonomies'] = $this->getPostTaxonomiesData($post);

        $includeAcf = filter_var($request['acf'] ?? null, FILTER_VALIDATE_BOOLEAN)
            || filter_var($request['with_acf'] ?? null, FILTER_VALIDATE_BOOLEAN);
        $fieldsParam = $request['fields'] ?? '';
        $acfFieldNames = [];
        if (is_string($fieldsParam) && $fieldsParam !== '') {
            $acfFieldNames = array_values(array_filter(array_map('trim', explode(',', $fieldsParam))));
        }
        $includeAcf = $includeAcf || !empty($acfFieldNames);

        if ($includeAcf && function_exists('get_fields')) {
            $acfFields = get_fields($post->ID);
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
     * Lấy taxonomies của post và terms.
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
}
