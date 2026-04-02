<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\TaxonomyService;
use App\Services\LanguageService;
use WP_REST_Request;
use WP_REST_Response;

class TaxonomyController extends BaseController
{
    protected $taxonomyService;
    private $languageService;

    public function __construct()
    {
        $this->taxonomyService = new TaxonomyService();
        $this->languageService = new LanguageService();
    }

    /**
     * Detect language from request (simple, no middleware)
     */
    private function getLanguageFromRequest(WP_REST_Request $request): string
    {
        // 1. Check URL parameter 'lang'
        $langParam = $request->get_param('lang');
        if (!empty($langParam)) {
            return $langParam;
        }

        // 2. Check X-Language header
        $langHeader = $request->get_header('X-Language');
        if (!empty($langHeader)) {
            return $langHeader;
        }

        // 3. Return default language
        return $this->languageService->getDefaultLanguage();
    }

    /**
     * Get all taxonomies or terms for a specific taxonomy
     *
     * GET /wp-json/api/v1/taxonomies
     * GET /wp-json/api/v1/taxonomies?taxonomy=category
     * GET /wp-json/api/v1/taxonomies?taxonomy=category&limit=10&hide_empty=true
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request)
    {
        try {
            $taxonomy = $request->get_param('taxonomy');

            // If no specific taxonomy requested, return all taxonomies
            if (empty($taxonomy)) {
                $taxonomies = $this->taxonomyService->getAllTaxonomies();
                $response = $this->success([
                    'items' => $taxonomies,
                    'count' => count($taxonomies),
                ]);
                $cacheStatus = $this->taxonomyService->getCacheStatus();
                return $this->addCacheStatusHeader($response, $cacheStatus);
            }

            // Get terms for specific taxonomy
            $params = $request->get_params();
            $lang = $this->getLanguageFromRequest($request);

            // Add language to params
            $params['lang'] = $lang;

            // Filter out non-valid params
            $validParams = [
                'taxonomy' => $taxonomy,
                'lang' => $lang,
                'limit' => isset($params['limit']) ? (int) $params['limit'] : 100,
                'hide_empty' => isset($params['hide_empty']) && filter_var($params['hide_empty'], FILTER_VALIDATE_BOOLEAN),
                'offset' => isset($params['offset']) ? (int) $params['offset'] : 0,
                'orderby' => isset($params['orderby']) ? sanitize_text_field($params['orderby']) : 'name',
                'order' => isset($params['order']) ? strtoupper(sanitize_text_field($params['order'])) : 'ASC',
                'parent' => isset($params['parent']) ? (int) $params['parent'] : null,
            ];

            $result = $this->taxonomyService->getTerms($taxonomy, $validParams);

            $response = new \WP_REST_Response([
                'success' => true,
                'data' => $result['items'] ?? [],
                'meta' => $result['meta'] ?? [],
            ], 200);

            $cacheStatus = $this->taxonomyService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Chi tiết 1 term theo slug. GET /taxonomy/{slug}
     * Params: lang, taxonomy (tùy chọn, thu hẹp tìm trong 1 taxonomy), acf=1, fields=...
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function showTermBySlug(WP_REST_Request $request): WP_REST_Response
    {
        $slug = $request->get_param('slug');
        if (empty($slug)) {
            return $this->error('slug is required (URL: /taxonomy/{slug})', 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );
        $params['lang'] = $this->getLanguageFromRequest($request);

        $data = $this->taxonomyService->getTermDetailBySlug($slug, $params);

        if ($data === null) {
            return $this->notFound('Term not found');
        }

        return $this->success($data);
    }

    /**
     * Get all terms for a taxonomy with pagination, limit, and ACF support
     * GET /get-all-taxonomy/{taxonomy}
     * Params: limit, paged, hide_empty, order, orderby, parent, lang, acf=1, fields=...
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getAllTerms(WP_REST_Request $request): WP_REST_Response
    {
        $taxonomy = $request->get_param('taxonomy');
        if (empty($taxonomy)) {
            return $this->error('taxonomy is required (URL: /get-all-taxonomy/category, /get-all-taxonomy/product_cat, ...)', 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );
        $params['lang'] = $this->getLanguageFromRequest($request);

        $result = $this->taxonomyService->getAllTerms($taxonomy, $params);

        if (!$result['success']) {
            return $this->error($result['message'] ?? 'Failed to get terms', 400);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Get all Rank Math SEO meta for a taxonomy term
     *
     * GET /get-seo-title?slug=...&taxonomy=services&lang=en
     * - slug: required
     * - taxonomy: optional (default: services)
     * - lang: optional (fallback from X-Language header or default language)
     */
    public function getSeoTitle(WP_REST_Request $request): WP_REST_Response
    {
        $validated = $this->validate($request, [
            'slug' => 'required|max:200',
            'taxonomy' => 'sometimes|max:64',
            'lang' => 'sometimes|max:10',
        ]);

        $slug = sanitize_title($validated['slug'] ?? '');
        if ($slug === '') {
            return $this->error('Invalid slug', 422);
        }

        $taxonomy = sanitize_key($validated['taxonomy'] ?? 'services');
        if ($taxonomy === '' || !taxonomy_exists($taxonomy)) {
            return $this->notFound("Taxonomy '{$taxonomy}' does not exist");
        }

        $lang = !empty($validated['lang'])
            ? sanitize_text_field($validated['lang'])
            : $this->getLanguageFromRequest($request);

        $term = get_term_by('slug', $slug, $taxonomy);
        if (empty($term) || is_wp_error($term)) {
            return $this->notFound('Taxonomy term not found');
        }

        // If Polylang exists and lang is requested, try to return the translated term
        if (!empty($lang) && function_exists('pll_get_term_translations')) {
            $translations = pll_get_term_translations((int) $term->term_id);
            if (is_array($translations) && isset($translations[$lang])) {
                $translatedTermId = (int) $translations[$lang];
                if ($translatedTermId > 0) {
                    $translated = get_term($translatedTermId, $taxonomy);
                    if (!empty($translated) && !is_wp_error($translated)) {
                        $term = $translated;
                    }
                }
            }
        }

        $termId = (int) $term->term_id;

        // Return ALL Rank Math-related term meta (keys can differ by version/setup).
        $allMeta = get_term_meta($termId);
        $rankMathMeta = [];

        if (is_array($allMeta)) {
            foreach ($allMeta as $key => $values) {
                if (!is_string($key)) {
                    continue;
                }
                if (strpos($key, 'rank_math_') !== 0 && strpos($key, '_rank_math_') !== 0) {
                    continue;
                }

                // get_term_meta($id) returns array-of-values per key
                $value = null;
                if (is_array($values) && array_key_exists(0, $values)) {
                    $value = maybe_unserialize($values[0]);
                } else {
                    $value = maybe_unserialize($values);
                }

                $rankMathMeta[$key] = $value;
            }
        }

        // Backward-friendly: also expose seo_title (fallback to term name)
        $seoTitle = $rankMathMeta['rank_math_title'] ?? $rankMathMeta['_rank_math_title'] ?? null;
        if (!is_string($seoTitle) || $seoTitle === '') {
            $seoTitle = (string) $term->name;
        }

        return $this->success([
            'term' => [
                'id' => $termId,
                'taxonomy' => $term->taxonomy,
                'slug' => $term->slug,
                'lang' => $lang ?: null,
            ],
            'seo_title' => $seoTitle,
            'rank_math' => $rankMathMeta,
        ]);
    }
}
