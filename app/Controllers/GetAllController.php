<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\GetAllService;
use App\Services\LanguageService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * API get-all: GET /get-all/{post_type} (danh sách)
 */
class GetAllController extends BaseController
{
    protected $getAllService;
    private $languageService;

    public function __construct()
    {
        $this->getAllService = new GetAllService();
        $this->languageService = new LanguageService();
    }

    private function getLanguageFromRequest(WP_REST_Request $request): string
    {
        $langParam = $request->get_param('lang');
        if (!empty($langParam)) {
            return $langParam;
        }
        $langHeader = $request->get_header('X-Language');
        if (!empty($langHeader)) {
            return $langHeader;
        }
        return $this->languageService->getDefaultLanguage();
    }

    /**
     * GET /get-all/{post_type}
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $postType = $request->get_param('post_type');
        if (empty($postType)) {
            return $this->error('post_type is required (in URL: /get-all/post, /get-all/products, ...)', 400);
        }

        $params = array_merge(
            $request->get_url_params(),
            $request->get_query_params()
        );
        $params['lang'] = $this->getLanguageFromRequest($request);

        $result = $this->getAllService->getAll($postType, $params);

        return new WP_REST_Response($result, 200);
    }
}
