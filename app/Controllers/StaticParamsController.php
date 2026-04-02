<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\StaticParamsService;
use WP_REST_Request;

class StaticParamsController extends BaseController
{
    protected $staticParamsService;

    public function __construct()
    {
        $this->staticParamsService = new StaticParamsService();
    }

    /**
     * Generate static params by type
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function generate(WP_REST_Request $request)
    {
        try {
            $type = sanitize_text_field($request->get_param('type'));

            if (empty($type)) {
                return $this->error('Type parameter is required', 400);
            }

            $params = $this->staticParamsService->generate($type);

            return $this->success($params);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}

