<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\OptionsService;
use App\Services\LanguageService;
use WP_REST_Request;

class OptionsController extends BaseController
{
    protected $optionsService;
    private $languageService;

    public function __construct()
    {
        $this->optionsService = new OptionsService();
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
     * Get ACF options fields
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request)
    {
        try {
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

            $options = $this->optionsService->getOptions($fields, $lang);
            $response = $this->success($options);
            $cacheStatus = $this->optionsService->getCacheStatus();
            return $this->addCacheStatusHeader($response, $cacheStatus);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}