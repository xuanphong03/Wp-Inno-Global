<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\LanguageService;
use WP_REST_Request;

class LanguageController extends BaseController
{
    protected $languageService;

    public function __construct()
    {
        $this->languageService = new LanguageService();
    }

    /**
     * Get language information
     *
     * GET /wp-json/api/v1/languages
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function index(WP_REST_Request $request)
    {
        try {
            $languageInfo = $this->languageService->getLanguageInfo();

            // Add Polylang status
            $languageInfo['polylang_active'] = $this->languageService->isPolylangActive();

            return $this->success($languageInfo);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Switch language
     *
     * POST /wp-json/api/v1/languages/switch
     * Body: { "lang": "en" }
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function switch(WP_REST_Request $request)
    {
        try {
            $lang = $request->get_param('lang');

            if (empty($lang)) {
                return $this->error('Language code is required', 400);
            }

            // Get current user ID
            $userId = get_current_user_id();

            // Switch language
            $success = $this->languageService->switchLanguage($lang, $userId);

            if ($success) {
                return $this->success([
                    'language' => $lang,
                    'message' => 'Language switched successfully'
                ], 'Language switched successfully');
            }

            return $this->error('Invalid language code', 400);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Translate a key
     *
     * GET /wp-json/api/v1/languages/translate?key=login_successfully
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function translate(WP_REST_Request $request)
    {
        try {
            $key = $request->get_param('key');
            $lang = $request->get_param('lang'); // Optional: override language

            if (empty($key)) {
                return $this->error('Translation key is required', 400);
            }

            // Get translations for the key in all languages
            $translations = $this->languageService->getTranslationsForKey($key);

            return $this->success([
                'key' => $key,
                'translations' => $translations
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }

    /**
     * Get all translations for a language
     *
     * GET /wp-json/api/v1/languages/translations?lang=en
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function translations(WP_REST_Request $request)
    {
        try {
            // Get language from request
            $lang = $request->get_param('lang');

            // If no lang specified, use current/default language
            if (empty($lang)) {
                $lang = $this->languageService->getDefaultLanguage();
            }

            // Load translations file
            $langFile = get_template_directory() . '/languages/api-' . $lang . '.json';

            $translations = [];
            if (file_exists($langFile)) {
                $content = file_get_contents($langFile);
                $translations = json_decode($content, true) ?: [];
            }

            return $this->success([
                'language' => $lang,
                'translations' => $translations
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 500);
        }
    }
}
