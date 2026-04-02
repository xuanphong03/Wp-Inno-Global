<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\PageService;
use App\Services\LanguageService;
use WP_REST_Request;

class PageController extends BaseController
{
    protected $pageService;
    private $languageService;

    public function __construct()
    {
        $this->pageService = new PageService();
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
     * Get page by ID
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function show(WP_REST_Request $request)
    {
        try {
            $id = (int) $request->get_param('id');

            if (!$id) {
                return $this->error('Page ID is required', 400);
            }

            $queryParams = $request->get_query_params();

            // Get fields parameter
            $fieldsParam = $queryParams['fields'] ?? $request->get_param('fields');

            $fields = null;
            if (!empty($fieldsParam) && is_string($fieldsParam)) {
                $fields = array_values(array_filter(
                    array_map('trim', explode(',', $fieldsParam)),
                    function ($value) {
                        return $value !== '';
                    }
                ));
            }

            // Get language directly from request
            $lang = $this->getLanguageFromRequest($request);

            $page = $this->pageService->getById($id, $fields, $lang);
            $response = $this->success($page);
            $cacheStatus = $this->pageService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\App\Core\Exceptions\NotFoundException $e) {
            return $this->notFound($e->getMessage());
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}
