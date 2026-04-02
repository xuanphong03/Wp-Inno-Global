<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\SeoHeadService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * SEO endpoints.
 */
class SeoController extends BaseController
{
    private SeoHeadService $seoHeadService;

    public function __construct()
    {
        $this->seoHeadService = new SeoHeadService();
    }

    /**
     * GET /seo/head/{slug}
     * Query: post_type (optional), lang (optional)
     *
     * Trả payload giống RankMath getHead, nhưng đảm bảo <title> khớp với slug.
     */
    public function headBySlug(WP_REST_Request $request): WP_REST_Response
    {
        $slug = (string) $request->get_param('slug');
        if (trim($slug) === '') {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'slug is required (URL: /seo/head/{slug})',
            ], 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );

        try {
            $result = $this->seoHeadService->getRankMathHeadBySlug($slug, $params);
            $status = !empty($result['success']) ? 200 : 400;
            return new WP_REST_Response($result, $status);
        } catch (\App\Core\Exceptions\NotFoundException $e) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        } catch (\Exception $e) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /seo/head-term/{slug}
     * Query: taxonomy (optional), lang (optional)
     *
     * Trả payload giống RankMath getHead, nhưng đảm bảo <title> khớp với term slug.
     */
    public function headTermBySlug(WP_REST_Request $request): WP_REST_Response
    {
        $slug = (string) $request->get_param('slug');
        if (trim($slug) === '') {
            return new WP_REST_Response([
                'success' => false,
                'message' => 'slug is required (URL: /seo/head-term/{slug})',
            ], 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );

        try {
            $result = $this->seoHeadService->getRankMathHeadByTermSlug($slug, $params);
            $status = !empty($result['success']) ? 200 : 400;
            return new WP_REST_Response($result, $status);
        } catch (\App\Core\Exceptions\NotFoundException $e) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        } catch (\Exception $e) {
            return new WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}

