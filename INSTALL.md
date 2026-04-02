# Installation Guide

## Cài đặt Dependencies

Theme này sử dụng Firebase JWT library cho chức năng authentication. Để cài đặt:

```bash
composer install
```

Hoặc nếu chưa có Composer, cài đặt Composer trước:

```bash
# macOS/Linux
curl -sS https://getcomposer.org/installer | php

# Sau đó chạy
php composer.phar install
```

## Cấu hình JWT

Thêm vào `wp-config.php`:

```php
define('JWT_SECRET_KEY', 'your-super-secret-key-here-min-32-characters');
define('JWT_ACCESS_EXPIRE', 7200);        // 2 giờ
define('JWT_REFRESH_EXPIRE', 604800);     // 7 ngày
```

## Database Tables

Theme sẽ tự động tạo các bảng cần thiết khi sử dụng:
- `wp_okhub_jwt_blacklist` - Lưu blacklisted tokens
- `wp_okhub_jwt_sessions` - Lưu sessions đa thiết bị
- `wp_okhub_password_resets` - Lưu password reset tokens

