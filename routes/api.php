<?php

use App\Core\Router;

// Đảm bảo class get-all và detail được load (tránh lỗi "Controller not found" khi dùng classmap-authoritative)
require_once dirname(__DIR__) . '/app/Services/GetAllService.php';
require_once dirname(__DIR__) . '/app/Controllers/GetAllController.php';
require_once dirname(__DIR__) . '/app/Services/PostTypeDetailService.php';
require_once dirname(__DIR__) . '/app/Controllers/PostTypeDetailController.php';
require_once dirname(__DIR__) . '/app/Services/SeoHeadService.php';
require_once dirname(__DIR__) . '/app/Controllers/SeoController.php';
require_once dirname(__DIR__) . '/app/Services/SlugsService.php';
require_once dirname(__DIR__) . '/app/Controllers/SlugsController.php';
use App\Core\Middleware\JWTAuthMiddleware;
use App\Core\Middleware\SalesRoleMiddleware;
use App\Core\Middleware\AdminRoleMiddleware;
use App\Core\Middleware\RateLimitMiddleware;

add_action('rest_api_init', function () {
	// Language routes (public)
// 	Router::get('/languages', 'LanguageController@index');
// 	Router::post('/languages/switch', 'LanguageController@switch');

// 	// Authentication routes (public) - with rate limiting
// 	Router::post('/auth/login', 'AuthController@login', [
// 		new RateLimitMiddleware('auth_login', 5)
// 	]);
// 	Router::post('/auth/register', 'AuthController@register', [
// 		new RateLimitMiddleware('auth_register', 10)
// 	]);
// 	Router::post('/auth/refresh', 'AuthController@refresh', [
// 		new RateLimitMiddleware('auth_refresh', 10)
// 	]);
// 	Router::post('/auth/forgot-password', 'AuthController@forgotPassword', [
// 		new RateLimitMiddleware('auth_forgot_password', 5)
// 	]);
// 	Router::post('/auth/reset-password', 'AuthController@resetPassword', [
// 		new RateLimitMiddleware('auth_reset_password', 5)
// 	]);
// 	Router::post('/auth/verify-otp-and-reset', 'AuthController@verifyOtpAndReset', [
// 		new RateLimitMiddleware('auth_verify_otp', 5)
// 	]);
// 	Router::post('/auth/verify-otp-only', 'AuthController@verifyOtpOnly', [
// 		new RateLimitMiddleware('auth_verify_otp', 5)
// 	]);
// 	Router::post('/auth/email-by-username', 'AuthController@getEmailByUsername', [
// 		new RateLimitMiddleware('auth_email_lookup', 10)
// 	]);
// 	Router::get('/auth/validate-reset-token', 'AuthController@validateResetToken', [
// 		new RateLimitMiddleware('auth_validate_token', 10)
// 	]);
// 	Router::post('/auth/social/login', 'AuthController@socialLogin', [
// 		new RateLimitMiddleware('auth_social_login', 5)
// 	]);

	Router::post('/auth/login', 'AuthController@login');
	Router::post('/auth/register', 'AuthController@register');
	Router::post('/auth/refresh', 'AuthController@refresh');
	Router::post('/auth/forgot-password', 'AuthController@forgotPassword');
	Router::post('/auth/reset-password', 'AuthController@resetPassword');
	Router::post('/auth/verify-otp-and-reset', 'AuthController@verifyOtpAndReset');
	Router::post('/auth/verify-otp-only', 'AuthController@verifyOtpOnly');
	Router::post('/auth/email-by-username', 'AuthController@getEmailByUsername');
	Router::get('/auth/validate-reset-token', 'AuthController@validateResetToken');
	Router::post('/auth/social/login', 'AuthController@socialLogin');

	// Authentication routes (protected)
	Router::get('/auth/verify', 'AuthController@verify', [JWTAuthMiddleware::class]);
	Router::get('/auth/me', 'AuthController@me', [JWTAuthMiddleware::class]);
	Router::get('/auth/sessions', 'AuthController@getSessions', [JWTAuthMiddleware::class]);
	Router::post('/auth/logout', 'AuthController@logout', [JWTAuthMiddleware::class]);
	Router::post('/auth/logout-all', 'AuthController@logoutAll', [JWTAuthMiddleware::class]);
	Router::post('/auth/change-password', 'AuthController@changePassword', [JWTAuthMiddleware::class]);
	Router::put('/auth/profile', 'AuthController@updateProfile', [JWTAuthMiddleware::class]);
	Router::post('/auth/avatar', 'AuthController@uploadAvatar', [JWTAuthMiddleware::class]);

	// Options routes (public)
	Router::get('/options', 'OptionsController@index');

	// Page routes (public)
	Router::get('/pages/{id}', 'PageController@show');
	Router::get('/taxonomies', 'TaxonomyController@index');
	// Term detail theo slug: GET /taxonomy/{slug}. Params: lang, taxonomy (tùy chọn), acf=1, fields=...
	Router::get('/taxonomy/{slug}', 'TaxonomyController@showTermBySlug');
	// Get all terms của 1 taxonomy: GET /get-all-taxonomy/{taxonomy}. Params: limit, paged, hide_empty, order, orderby, parent, lang, s (search), acf=1, fields=...
	Router::get('/get-all-taxonomy/{taxonomy}', 'TaxonomyController@getAllTerms');

	// Blog routes (public)
	Router::get('/blogs', 'BlogController@index');
	Router::get('/blogs/{slug}', 'BlogController@show');
	Router::get('/blog-categories', 'BlogController@getCategories');

	// Static params routes (public - for Next.js static generation)
	Router::get('/generate-static-params/{type}', 'StaticParamsController@generate');

	// Slugs: mảng slug theo post_type. GET /slugs?post_type={post_type}&lang={lang}. Params: post_type (bắt buộc), lang (tùy chọn hoặc X-Language), limit (tùy chọn)
	Router::get('/slugs', 'SlugsController@index');

	// Get-all: danh sách theo post_type. Params: acf=1 (hoặc with_acf=1), fields=field1,field2 (chỉ ACF)
	Router::get('/get-all/{post_type}', 'GetAllController@index');

	// Detail: chi tiết 1 post theo slug. Params: post_type (tùy chọn), acf=1, fields=...
	Router::get('/detail/{slug}', 'PostTypeDetailController@showBySlug');

	// SEO Head (RankMath) theo slug: GET /seo/head/{slug}. Params: post_type (tùy chọn), lang (tùy chọn)
	// Chỉ đảm bảo <title> khớp với slug, các thẻ khác giữ nguyên như RankMath trả về.
	Router::get('/seo/head/{slug}', 'SeoController@headBySlug');

	// SEO Head (RankMath) theo term slug: GET /seo/head-term/{slug}. Params: taxonomy (tùy chọn), lang (tùy chọn)
	// Chỉ đảm bảo <title> khớp với term, các thẻ khác giữ nguyên như RankMath trả về.
	Router::get('/seo/head-term/{slug}', 'SeoController@headTermBySlug');
});
