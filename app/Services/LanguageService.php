<?php

namespace App\Services;

use DirectoryIterator;

/**
 * Language Service for Polylang Integration
 * Handles translations and language detection
 */
class LanguageService
{
    private $translations = [];
    private $currentLanguage = 'vi';
    private $defaultLanguage = 'vi';
    private $availableLanguages = [];
    private $languageNames = [];

    public function __construct()
    {
        $this->loadAvailableLanguages();
        $this->loadTranslations($this->getCurrentLanguage());
    }

    /**
     * Load available languages from Polylang or local files
     */
    private function loadAvailableLanguages()
    {
        // Check if Polylang is active
        if (function_exists('pll_languages_list')) {
            $pll_languages = pll_languages_list(['fields' => 'slug']);
            $pll_names = pll_languages_list(['fields' => 'name']);

            if (!empty($pll_languages)) {
                foreach ($pll_languages as $index => $slug) {
                    $this->availableLanguages[] = $slug;
                    $this->languageNames[$slug] = $pll_names[$index] ?? $slug;
                }
                return;
            }
        }

        // Fallback to local language files
        $this->availableLanguages = ['vi', 'en'];
        $this->languageNames = [
            'vi' => 'Tiếng Việt',
            'en' => 'English'
        ];
    }

    /**
     * Load translations for current language
     */
    private function loadTranslations(string $lang)
    {
        $langFile = get_template_directory() . '/languages/api-' . $lang . '.json';

        if (file_exists($langFile)) {
            $content = file_get_contents($langFile);
            $this->translations = json_decode($content, true) ?: [];
        }
    }

    /**
     * Get current language
     */
    public function getCurrentLanguage(): string
    {
        return $this->currentLanguage;
    }

    /**
     * Set current language
     */
    public function setLanguage(string $lang): bool
    {
        if (in_array($lang, $this->availableLanguages)) {
            $this->currentLanguage = $lang;
            $this->loadTranslations($lang);

            return true;
        }
        return false;
    }

    /**
     * Get default language
     */
    public function getDefaultLanguage(): string
    {
        // Check Polylang default
        if (function_exists('pll_default_language')) {
            return pll_default_language('slug') ?: $this->defaultLanguage;
        }
        return $this->defaultLanguage;
    }

    /**
     * Get available languages
     */
    public function getAvailableLanguages(): array
    {
        return $this->availableLanguages;
    }

    /**
     * Get language name
     */
    public function getLanguageName(string $slug): string
    {
        return $this->languageNames[$slug] ?? $slug;
    }

    /**
     * Translate a key
     */
    public function translate(string $key, string $lang = null): string
    {
        $lang = $lang ?? $this->currentLanguage;

        // Load translations for requested language if different
        if ($lang !== $this->currentLanguage) {
            $this->loadTranslationsForLang($lang);
        }

        return $this->translations[$key] ?? $key;
    }

    /**
     * Load translations for specific language
     */
    private function loadTranslationsForLang(string $lang)
    {
        $langFile = get_template_directory() . '/languages/api-' . $lang . '.json';

        if (file_exists($langFile)) {
            $content = file_get_contents($langFile);
            return json_decode($content, true) ?: [];
        }
        return [];
    }

    /**
     * Get all translations for a key across languages
     */
    public function getTranslationsForKey(string $key): array
    {
        $result = [];

        foreach ($this->availableLanguages as $lang) {
            $translations = $this->loadTranslationsForLang($lang);
            $result[$lang] = $translations[$key] ?? $key;
        }

        return $result;
    }

    /**
     * Get language from request - only from explicit params, else default
     */
    public function getLanguageFromRequest($request): string
    {
        // 1. Check URL parameter 'lang'
        $langParam = $request->get_param('lang');
        if (!empty($langParam) && in_array($langParam, $this->availableLanguages)) {
            return $langParam;
        }

        // 2. Check X-Language header
        $langHeader = $request->get_header('X-Language');
        if (!empty($langHeader) && in_array($langHeader, $this->availableLanguages)) {
            return $langHeader;
        }

        // 3. Return default language (no auto-detection)
        return $this->getDefaultLanguage();
    }

    /**
     * Parse Accept-Language header
     */
    private function parseAcceptLanguage(string $header): ?string
    {
        $languages = explode(',', $header);
        $langMap = [
            'vi' => 'vi',
            'vn' => 'vi',
            'en' => 'en',
            'en-us' => 'en',
            'en-gb' => 'en',
        ];

        foreach ($languages as $lang) {
            $parts = explode(';', trim($lang));
            $code = strtolower(trim($parts[0]));

            // Check exact match
            if (isset($langMap[$code])) {
                return $langMap[$code];
            }

            // Check partial match (e.g., 'vi-VN' -> 'vi')
            foreach ($langMap as $key => $mapped) {
                if (strpos($code, $key) === 0) {
                    return $mapped;
                }
            }
        }

        return null;
    }

    /**
     * Get language data for response
     */
    public function getLanguageInfo(): array
    {
        return [
            'current' => $this->currentLanguage,
            'default' => $this->getDefaultLanguage(),
            'available' => array_map(function ($slug) {
                return [
                    'code' => $slug,
                    'name' => $this->languageNames[$slug] ?? $slug
                ];
            }, $this->availableLanguages)
        ];
    }

    /**
     * Switch language via API (store in session or user meta)
     */
    public function switchLanguage(string $lang, $userId = null): bool
    {
        if (!in_array($lang, $this->availableLanguages)) {
            return false;
        }

        if ($userId) {
            // Store user preference
            update_user_meta($userId, 'user_language', $lang);
        } else {
            // Store in session (for guest users)
            if (!session_id()) {
                session_start();
            }
            $_SESSION['user_language'] = $lang;
        }

        return true;
    }

    /**
     * Filter query by language for Polylang
     */
    public function filterByLanguage($query, string $lang = null)
    {
        $lang = $lang ?? $this->currentLanguage;

        if (function_exists('pll_where')) {
            // Polylang integration
            add_filter('posts_where', function ($where) use ($lang) {
                global $wpdb;
                return $where . $wpdb->prepare(
                    " AND {$wpdb->posts}.ID IN (SELECT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN (SELECT term_taxonomy_id FROM {$wpdb->term_relationships} WHERE object_id = {$wpdb->posts}.ID AND term_taxonomy_id IN (SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'language' AND term_id IN (SELECT term_id FROM {$wpdb->terms} WHERE slug = %s)))",
                    $lang
                );
            });
        }

        return $query;
    }

    /**
     * Get posts translated in specific language
     */
    public function getTranslatedPostIds(int $postId, string $targetLang = null): array
    {
        $targetLang = $targetLang ?? $this->currentLanguage;

        if (function_exists('pll_get_post_translations')) {
            return array_keys(pll_get_post_translations($postId));
        }

        return [$postId];
    }

    /**
     * Check if Polylang is active
     */
    public function isPolylangActive(): bool
    {
        return function_exists('pll_languages_list');
    }

    /**
     * Get translated term (category, tag) in specific language
     */
    public function getTranslatedTerm(int $termId, string $targetLang = null): ?int
    {
        $targetLang = $targetLang ?? $this->currentLanguage;

        if (function_exists('pll_get_term_translations')) {
            $translations = pll_get_term_translations($termId);
            return $translations[$targetLang] ?? null;
        }

        return $termId;
    }

    /**
     * Get translated post in specific language
     */
    public function getTranslatedPost(int $postId, string $targetLang = null): ?int
    {
        $targetLang = $targetLang ?? $this->currentLanguage;

        if (function_exists('pll_get_post_translations')) {
            $translations = pll_get_post_translations($postId);
            return $translations[$targetLang] ?? null;
        }

        return $postId;
    }
}
