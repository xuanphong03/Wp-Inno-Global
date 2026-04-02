<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Core\Exceptions\NotFoundException;

/**
 * SeoHeadService
 * - Lấy RankMath head theo permalink thật của post (resolve từ slug)
 * - Chỉ đảm bảo <title> khớp với post/slug, các meta khác giữ nguyên
 */
class SeoHeadService extends BaseService
{
    /**
     * @param string $slug slug/path (VD: structural-engineering)
     * @param array $request query params: post_type (optional), lang (optional)
     * @return array{success:bool, head?:string, message?:string}
     */
    public function getRankMathHeadBySlug(string $slug, array $request = []): array
    {
        $slug = sanitize_title($slug);
        if ($slug === '') {
            return [
                'success' => false,
                'message' => 'slug is required',
            ];
        }

        $postType = isset($request['post_type']) ? sanitize_key($request['post_type']) : null;
        $lang = isset($request['lang']) ? sanitize_text_field($request['lang']) : null;

        $result = $this->runInPolylangLanguage($lang, function () use ($slug, $postType) {
            $post = $this->findPostBySlugAnyType($slug, $postType);
            $url = get_permalink($post);
            if (empty($url) || !is_string($url)) {
                throw new NotFoundException("Permalink for slug '{$slug}' not found");
            }

            $rankMath = $this->callRankMathGetHead($url);
            if (!is_array($rankMath) || empty($rankMath['success']) || empty($rankMath['head']) || !is_string($rankMath['head'])) {
                return [
                    'success' => false,
                    'message' => 'RankMath getHead failed',
                    'data' => $rankMath,
                ];
            }

            $desiredTitle = $this->buildWpTitleForPost($post->ID);
            $rankMath['head'] = $this->replaceHtmlTitle($rankMath['head'], $desiredTitle);

            return $rankMath;
        });

        return $result;
    }

    /**
     * Lấy RankMath head theo term slug (taxonomy).
     * Params: taxonomy (optional), lang (optional)
     *
     * @param string $slug term slug
     * @param array $request query params
     * @return array{success:bool, head?:string, message?:string}
     */
    public function getRankMathHeadByTermSlug(string $slug, array $request = []): array
    {
        $slug = sanitize_title($slug);
        if ($slug === '') {
            return [
                'success' => false,
                'message' => 'slug is required',
            ];
        }

        $taxonomy = isset($request['taxonomy']) ? sanitize_key($request['taxonomy']) : null;
        $lang = isset($request['lang']) ? sanitize_text_field($request['lang']) : null;

        $result = $this->runInPolylangLanguage($lang, function () use ($slug, $taxonomy) {
            $term = $this->findTermBySlugAnyTaxonomy($slug, $taxonomy);
            $url = get_term_link($term);

            if (is_wp_error($url) || empty($url) || !is_string($url)) {
                throw new NotFoundException("Term link for slug '{$slug}' not found");
            }

            $rankMath = $this->callRankMathGetHead($url);
            if (!is_array($rankMath) || empty($rankMath['success']) || empty($rankMath['head']) || !is_string($rankMath['head'])) {
                return [
                    'success' => false,
                    'message' => 'RankMath getHead failed',
                    'data' => $rankMath,
                ];
            }

            $desiredTitle = $this->buildWpTitleForTerm($term);
            $rankMath['head'] = $this->replaceHtmlTitle($rankMath['head'], $desiredTitle);

            return $rankMath;
        });

        return $result;
    }

    /**
     * Find post by slug in one type or any public type.
     *
     * @throws NotFoundException
     */
    private function findPostBySlugAnyType(string $slug, ?string $postType): \WP_Post
    {
        if (!empty($postType)) {
            return $this->findPostBySlugOrFail($slug, $postType);
        }

        $types = get_post_types(['public' => true], 'names');
        foreach ($types as $type) {
            $post = get_page_by_path($slug, OBJECT, $type);
            if ($post instanceof \WP_Post) {
                return $post;
            }
        }

        throw new NotFoundException("Post with slug '{$slug}' not found");
    }

    /**
     * Find term by slug in one taxonomy or all public taxonomies.
     *
     * @throws NotFoundException
     */
    private function findTermBySlugAnyTaxonomy(string $slug, ?string $taxonomy): \WP_Term
    {
        if (!empty($taxonomy)) {
            if (!taxonomy_exists($taxonomy)) {
                throw new NotFoundException("Taxonomy '{$taxonomy}' does not exist");
            }
            $term = get_term_by('slug', $slug, $taxonomy);
            if ($term instanceof \WP_Term && !is_wp_error($term)) {
                return $term;
            }
            throw new NotFoundException("Term with slug '{$slug}' not found in taxonomy '{$taxonomy}'");
        }

        $taxonomies = array_values(get_taxonomies(['public' => true], 'names'));
        foreach ($taxonomies as $tax) {
            if (!taxonomy_exists($tax)) {
                continue;
            }
            $term = get_term_by('slug', $slug, $tax);
            if ($term instanceof \WP_Term && !is_wp_error($term)) {
                return $term;
            }
        }

        throw new NotFoundException("Term with slug '{$slug}' not found");
    }

    /**
     * Call RankMath REST endpoint internally.
     *
     * @return array<string, mixed>|null
     */
    private function callRankMathGetHead(string $url): ?array
    {
        if (!function_exists('rest_do_request')) {
            return null;
        }

        $req = new \WP_REST_Request('GET', '/rankmath/v1/getHead');
        $req->set_param('url', $url);

        $res = rest_do_request($req);
        if (is_wp_error($res)) {
            return [
                'success' => false,
                'message' => $res->get_error_message(),
            ];
        }

        $data = $res->get_data();
        return is_array($data) ? $data : null;
    }

    /**
     * Build a WP-style title for the post: "{Post title} – {Site name}".
     */
    private function buildWpTitleForPost(int $postId): string
    {
        $postTitle = wp_strip_all_tags(get_the_title($postId));
        $siteName = wp_strip_all_tags(get_bloginfo('name'));

        $postTitle = trim((string) $postTitle);
        $siteName = trim((string) $siteName);

        if ($postTitle === '') {
            return $siteName !== '' ? $siteName : 'Untitled';
        }
        if ($siteName === '') {
            return $postTitle;
        }

        return $postTitle . ' – ' . $siteName;
    }

    /**
     * Build a WP-style title for the term archive: "{Term name} – {Site name}".
     */
    private function buildWpTitleForTerm(\WP_Term $term): string
    {
        $termName = wp_strip_all_tags($term->name ?? '');
        $siteName = wp_strip_all_tags(get_bloginfo('name'));

        $termName = trim((string) $termName);
        $siteName = trim((string) $siteName);

        if ($termName === '') {
            return $siteName !== '' ? $siteName : 'Untitled';
        }
        if ($siteName === '') {
            return $termName;
        }

        return $termName . ' – ' . $siteName;
    }

    /**
     * Replace (first) <title>...</title> in an HTML head string.
     * If missing, prepend one line at the start.
     */
    private function replaceHtmlTitle(string $headHtml, string $title): string
    {
        $safeTitle = esc_html($title);
        $newTitleTag = '<title>' . $safeTitle . '</title>';

        if (preg_match('/<title\b[^>]*>.*?<\/title>/is', $headHtml)) {
            return (string) preg_replace('/<title\b[^>]*>.*?<\/title>/is', $newTitleTag, $headHtml, 1);
        }

        return $newTitleTag . "\n" . $headHtml;
    }

    /**
     * Run callback within a specific Polylang language (if available).
     *
     * @template T
     * @param string|null $lang
     * @param callable():T $fn
     * @return T
     */
    private function runInPolylangLanguage(?string $lang, callable $fn)
    {
        if (empty($lang) || !function_exists('pll_current_language') || !function_exists('pll_switch_language')) {
            return $fn();
        }

        $prev = pll_current_language('slug');
        pll_switch_language($lang);
        try {
            return $fn();
        } finally {
            if (!empty($prev)) {
                pll_switch_language($prev);
            }
        }
    }
}

