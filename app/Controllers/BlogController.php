<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\BlogService;
use App\Services\LanguageService;
use WP_REST_Request;

class BlogController extends BaseController
{
    protected $blogService;
    private $languageService;

    public function __construct()
    {
        $this->blogService = new BlogService();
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
     * Get all blogs
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request)
    {
        try {
            $params = $request->get_params();

            // Get language directly from request
            $lang = $this->getLanguageFromRequest($request);
            if (!empty($lang)) {
                $params['lang'] = $lang;
            }

            $result = $this->blogService->getAll($params);
            // Return response directly to avoid duplicate "data" key from Response::success()
            $response = new \WP_REST_Response([
                'success' => true,
                'data' => $result['items'] ?? [],
                'meta' => $result['meta'] ?? []
            ], 200);
            $cacheStatus = $this->blogService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Get blog by slug
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function show(WP_REST_Request $request)
    {
        try {
            $slug = sanitize_text_field($request->get_param('slug'));

            // Get language directly from request
            $lang = $this->getLanguageFromRequest($request);
            $blog = $this->blogService->getBySlug($slug, $lang);
            $response = $this->success($blog);
            $cacheStatus = $this->blogService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\App\Core\Exceptions\NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Get all blog categories
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getCategories(WP_REST_Request $request)
    {
        try {
            $params = $request->get_params();

            // Get language directly from request
            $lang = $this->getLanguageFromRequest($request);
            if (!empty($lang)) {
                $params['lang'] = $lang;
            }

            $result = $this->blogService->getCategories($params);
            $response = new \WP_REST_Response([
                'success' => true,
                'data' => $result['items'] ?? [],
            ], 200);
            $cacheStatus = $this->blogService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}
