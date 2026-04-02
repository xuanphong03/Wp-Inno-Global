# WordPress REST API Theme Core

Theme core framework để phát triển WordPress REST API một cách có tổ chức và dễ mở rộng.

## Cấu trúc thư mục

```
api-theme/
├── app/                    # Application code
│   ├── Controllers/       # Controllers xử lý request
│   ├── Services/          # Business logic
│   ├── Helpers/          # Helper functions
│   └── Utils/             # Utility classes
├── core/                  # Core framework
│   ├── Base/              # Base classes
│   ├── Exceptions/        # Exception classes
│   ├── Http/              # HTTP utilities
│   ├── Middleware/        # Middleware classes
│   └── Validation/        # Validation system
└── routes/                # Route definitions
```

## Cài đặt

```bash
# Cài đặt dependencies
composer install

# Regenerate autoload (sau khi thêm class mới)
composer dump-autoload

# Production optimization
composer dump-autoload --no-dev --optimize
```

## Cách sử dụng

### 1. Tạo Controller

Extend từ `BaseController`:

```php
<?php

namespace App\Controllers;

use App\Core\Base\BaseController;
use App\Services\YourService;
use WP_REST_Request;

class YourController extends BaseController
{
    protected $service;

    public function __construct()
    {
        $this->service = new YourService();
    }

    public function index(WP_REST_Request $request)
    {
        $data = $this->service->getAll($request->get_params());
        return $this->success($data);
    }

    public function show(WP_REST_Request $request)
    {
        $id = (int) $request->get_param('id');
        $item = $this->service->getById($id);

        if (!$item) {
            return $this->notFound();
        }

        return $this->success($item);
    }
}
```

### 2. Tạo Service

Extend từ `BaseService`:

```php
<?php

namespace App\Services;

use App\Core\Base\BaseService;
use App\Utils\QueryBuilder;
use App\Core\Exceptions\NotFoundException;

class YourService extends BaseService
{
    private $post_type = 'your-post-type';

    public function getAll(array $request)
    {
        $request['post_type'] = $this->post_type;
        $args = QueryBuilder::build_query_args($request);
        $query = new \WP_Query($args);

        $data = [
            'data' => [],
            'meta' => $this->getPaginationMeta($query, $args)
        ];

        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $data['data'][] = $this->formatPostData($query->post);
            }
            wp_reset_postdata();
        }

        return $data;
    }

    public function getById(int $id)
    {
        $post = $this->findPostOrFail($id, $this->post_type);
        return $this->formatPostData($post);
    }
}
```

### 3. Đăng ký Routes

Trong `routes/api.php`:

```php
<?php

use App\Core\Router;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\PermissionMiddleware;

add_action('rest_api_init', function () {
    // Public route
    Router::get('/your-endpoint', 'YourController@index');

    // Protected route with authentication
    Router::get('/protected', 'YourController@show', [
        AuthMiddleware::class
    ]);

    // Route with permission check
    Router::post('/admin-only', 'YourController@create', [
        AuthMiddleware::class,
        PermissionMiddleware::class
    ]);
});
```

### 4. Validation

Sử dụng validation trong Controller:

```php
public function store(WP_REST_Request $request)
{
    try {
        $validated = $this->validate($request, [
            'title' => 'required|min:3|max:255',
            'email' => 'required|email',
            'age' => 'required|integer|min:18'
        ]);

        $item = $this->service->create($validated);
        return $this->success($item, 'Created successfully', 201);
    } catch (\App\Core\Exceptions\ValidationException $e) {
        return $this->error($e->getMessage(), 422, $e->getErrors());
    }
}
```

### 5. Response Methods

BaseController cung cấp các method helper:

-   `$this->success($data, $message, $status)` - Success response
-   `$this->error($message, $status, $errors)` - Error response
-   `$this->notFound($message)` - 404 response
-   `$this->unauthorized($message)` - 401 response
-   `$this->forbidden($message)` - 403 response

### 6. Request Helper

Sử dụng `RequestHelper` để lấy dữ liệu từ request:

```php
use App\Core\Http\RequestHelper;

$id = RequestHelper::getInt($request, 'id');
$name = RequestHelper::getString($request, 'name');
$tags = RequestHelper::getArray($request, 'tags');
$isActive = RequestHelper::getBool($request, 'active');
```

### 7. Middleware

#### AuthMiddleware

Kiểm tra user đã đăng nhập:

```php
Router::get('/profile', 'UserController@profile', [
    AuthMiddleware::class
]);
```

#### PermissionMiddleware

Kiểm tra quyền truy cập:

```php
Router::post('/admin', 'AdminController@action', [
    AuthMiddleware::class,
    PermissionMiddleware::class // Default: 'read'
]);
```

Với custom capability:

```php
$middleware = new PermissionMiddleware('manage_options');
Router::post('/admin', 'AdminController@action', [
    AuthMiddleware::class,
    $middleware
]);
```

#### CORSMiddleware

Thêm CORS headers:

```php
Router::get('/public-api', 'Controller@method', [
    new \App\Core\Middleware\CORSMiddleware(
        ['https://example.com'], // Allowed origins
        ['GET', 'POST'],          // Allowed methods
        ['Content-Type']          // Allowed headers
    )
]);
```

#### RateLimitMiddleware

Bảo vệ endpoint khỏi brute force:

```php
Router::post('/auth/login', 'AuthController@login', [
    new \App\Core\Middleware\RateLimitMiddleware('auth_login', 5) // 5 requests/5 phút
]);
```

### 8. Multi-language (Polylang)

Framework hỗ trợ đa ngôn ngữ với Polylang plugin.

**Language selection (per-request):**

Mỗi API request có thể chỉ định language:

-   `?lang=vi` (URL parameter)
-   `X-Language: vi` (Header)
-   **Default language** (Polylang setting) nếu không truyền

**Ví dụ:**

```bash
GET /wp-json/api/v1/blogs?lang=en    # Blogs tiếng Anh
GET /wp-json/api/v1/blogs            # Blogs mặc định (Polylang)
```

#### LanguageService Methods

```php
use App\Services\LanguageService;

$langService = new LanguageService();

// Lấy ngôn ngữ hiện tại
$currentLang = $langService->getCurrentLanguage();

// Lấy danh sách ngôn ngữ
$languages = $langService->getAvailableLanguages();
// ['vi' => 'Tiếng Việt', 'en' => 'English']

// Set ngôn ngữ
$langService->setLanguage('en');

// Translate một key
$message = $langService->translate('login_successfully');

// Lấy translation của một key trong tất cả các ngôn ngữ
$allTranslations = $langService->getTranslationsForKey('login_successfully');
// ['vi' => 'Đăng nhập thành công', 'en' => 'Login successfully']

// Lấy thông tin ngôn ngữ
$info = $langService->getLanguageInfo();
// ['current' => 'vi', 'default' => 'vi', 'available' => [...]]

// Kiểm tra Polylang có active không
$isPolylangActive = $langService->isPolylangActive();
```

#### Language API Endpoints

```http
# Lấy thông tin ngôn ngữ
GET /wp-json/api/v1/languages
Response:
{
    "success": true,
    "data": {
        "current": "vi",
        "default": "vi",
        "available": [
            {"code": "vi", "name": "Tiếng Việt"},
            {"code": "en", "name": "English"}
        ],
        "polylang_active": true
    }
}

# Đổi ngôn ngữ
POST /wp-json/api/v1/languages/switch
Body: { "lang": "en" }

# Translate một key
GET /wp-json/api/v1/languages/translate?key=login_successfully

# Lấy tất cả translations của ngôn ngữ hiện tại
GET /wp-json/api/v1/languages/translations
```

#### Translation Files

Thêm file translations trong thư mục `languages/`:

```json
// languages/api-vi.json
{
    "welcome": "Xin chào",
    "login_successfully": "Đăng nhập thành công"
}

// languages/api-en.json
{
    "welcome": "Welcome",
    "login_successfully": "Login successfully"
}
```

#### Polylang Integration

Nếu Polylang active, service sẽ:

-   Tự động lấy danh sách ngôn ngữ từ Polylang settings
-   Lọc posts theo ngôn ngữ
-   Hỗ trợ lấy bản dịch của post/term

### 9. Exception Handling

Framework tự động xử lý exceptions:

```php
// Trong Service
use App\Core\Exceptions\NotFoundException;

public function getById(int $id)
{
    $post = $this->findPostOrFail($id, 'post');
    return $post;
}

// Exception sẽ tự động được convert thành error response
```

## Response Format

### Success Response

```json
{
    "success": true,
    "data": { ... },
    "message": "Optional message"
}
```

### Error Response

```json
{
    "success": false,
    "message": "Error message",
    "errors": { ... } // Optional validation errors
}
```

## Validation Rules

-   `required` - Field bắt buộc
-   `email` - Email hợp lệ
-   `min:n` - Tối thiểu n ký tự/số
-   `max:n` - Tối đa n ký tự/số
-   `numeric` - Phải là số
-   `integer` - Phải là số nguyên
-   `in:value1,value2` - Phải nằm trong danh sách

## HTTP Methods

Router hỗ trợ các methods:

-   `Router::get()`
-   `Router::post()`
-   `Router::put()`
-   `Router::patch()`
-   `Router::delete()`

## Best Practices

1. **Controllers**: Chỉ xử lý request/response, không chứa business logic
2. **Services**: Chứa toàn bộ business logic
3. **Validation**: Luôn validate input trong Controller
4. **Exceptions**: Sử dụng custom exceptions để xử lý lỗi rõ ràng
5. **Response**: Luôn sử dụng helper methods từ BaseController
6. **Middleware**: Sử dụng middleware cho authentication và authorization

---

## Production Readiness Notes

### ✅ Đã tối ưu

| Category               | Status | Notes                                                 |
| ---------------------- | ------ | ----------------------------------------------------- |
| **Architecture**       | ✅     | MVC structure, clear separation of concerns           |
| **Autoloading**        | ✅     | PSR-4 via Composer với classmap cho core/             |
| **Authentication**     | ✅     | JWT-based, token refresh, session management          |
| **Authorization**      | ✅     | Role-based middleware (Admin, Sales, JWT)             |
| **Rate Limiting**      | ✅     | Database-backed, configurable per endpoint            |
| **Validation**         | ✅     | Custom validator với common rules                     |
| **Error Handling**     | ✅     | Custom exceptions, centralized response format        |
| **Security Headers**   | ✅     | Cache control, XML-RPC disabled, X-Powered-By removed |
| **Environment Config** | ✅     | Env detection (dev/prod), version constants           |

### ⚠️ Cần lưu ý khi deploy

1. **Database Tables**: Theme tự động tạo các tables cần thiết:

    - `wp_okhub_rate_limits` - Rate limiting
    - `wp_okhub_sessions` - Session management
    - `wp_okhub_reset_tokens` - Password reset tokens

2. **WordPress Options**: Theme tạo options:

    - `api_theme_rewrite_flushed` - Rewrite rules
    - `okhub_jwt_*` - JWT settings (nếu dùng AdminMenu)

3. **Cron Jobs**: Kiểm tra nếu có scheduled tasks

4. **File Permissions**: Đảm bảo uploads folder writable cho avatar uploads

### 🔧 Đề xuất cải tiến (tùy chọn)

1. **Logging**: Thêm Monolog integration (đã có trong vendor) cho structured logging
2. **API Versioning**: Thêm URL prefix versioning (`/v1/`, `/v2/`)
3. **Response Caching**: Thêm Redis/Object caching cho public endpoints
4. **Health Check**: Thêm endpoint `/health` cho monitoring
5. **Request/Response Logging**: Log API usage cho analytics
6. **Unit Tests**: Thêm PHPUnit coverage cho critical services
7. **Input Sanitization**: Review và consistently sanitize tất cả inputs

### 🚀 Production Commands

```bash
# Install dependencies
composer install --no-dev --optimize-autoloader

# Regenerate optimized autoload
composer dump-autoload --no-dev --optimize

# Clear any caches
wp cache flush

# Flush rewrite rules
flush_rewrite_rules
```

### 📦 Dependencies

| Package                  | Purpose                    |
| ------------------------ | -------------------------- |
| firebase/php-jwt         | JWT authentication         |
| phpoffice/phpspreadsheet | Excel/Google Sheets export |
| maennchen/zipstream-php  | ZIP file generation        |
| google/apiclient         | Google OAuth & APIs        |
| dompdf                   | PDF generation             |

### 🏗️ Project Stats

-   **Controllers**: 6 (Auth, Blog, Options, Page, StaticParams, Language)
-   **Services**: 17 (Authentication, Sessions, Rate limiting, Language, etc.)
-   **Middleware**: 11 (JWT, Roles, Permissions, Rate limiting, CORS, Language)
-   **Exceptions**: 3 (Api, NotFound, Validation)
-   **Database Tables**: 3 (Sessions, Rate limits, Reset tokens)
