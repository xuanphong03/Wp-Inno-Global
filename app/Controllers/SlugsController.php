<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\SlugsService;
use App\Services\LanguageService;
use WP_REST_Request;
use WP_REST_Response;

/**
 * API slugs: GET /slugs?post_type={post_type}&lang={lang}
 * Trả về mảng slug của post type (theo ngôn ngữ nếu truyền lang).
 */
class SlugsController extends BaseController
{
    protected $slugsService;
    private $languageService;

    public function __construct()
    {
        $this->slugsService = new SlugsService();
        $this->languageService = new LanguageService();
    }

    private function getLanguageFromRequest(WP_REST_Request $request): ?string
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
     * GET /slugs?post_type={post_type}&lang={lang}
     * Query: post_type (bắt buộc), lang (tùy chọn - hoặc header X-Language), limit (tùy chọn)
     */
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $postType = $request->get_param('post_type');
        if (empty($postType)) {
            return $this->error('post_type is required (e.g. ?post_type=post)', 400);
        }

        $params = array_merge(
            $request->get_query_params(),
            ['lang' => $this->getLanguageFromRequest($request)]
        );
        $slugs = $this->slugsService->getSlugs($postType, $params);

        return new WP_REST_Response($slugs, 200);
    }
}
