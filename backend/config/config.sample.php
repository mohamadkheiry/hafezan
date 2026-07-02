<?php
/**
 * این فایل توسط نصاب (installer) به صورت خودکار در config/config.php ساخته می‌شود.
 * نسخه نمونه فقط برای مرجع/بازنشانی دستی نگه داشته شده و توسط برنامه استفاده نمی‌شود.
 */
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => '3306',
        'name'     => 'database_name',
        'user'     => 'database_user',
        'pass'     => 'database_password',
        'prefix'   => 'hzf_',
        'charset'  => 'utf8mb4',
    ],
    'app' => [
        'site_name'       => 'تشکل قرآنی حافظان صادق',
        'base_url'        => 'https://example.com',
        'default_locale'  => 'fa',
        'supported_locales' => ['fa', 'en', 'ar'],
        'app_key'         => 'CHANGE_ME_32_BYTE_RANDOM_KEY',
        'installed'       => false,
        'timezone'        => 'Asia/Tehran',
        'debug'           => false,
    ],
];
