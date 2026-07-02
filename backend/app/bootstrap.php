<?php
/**
 * Bootstrap مشترک بین همه‌ی نقاط ورود (index.php سایت، api/index.php، cron/*).
 * سازگار با PHP 7.4 به بالا - بدون هیچ‌گونه وابستگی Composer.
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_CONFIG_FILE', APP_ROOT . '/config/config.php');
define('APP_INSTALL_LOCK', APP_ROOT . '/config/installed.lock');

// --- Autoloader ساده PSR-4 برای فضای نام App\ ---
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $path = APP_ROOT . '/app/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($path)) {
        require $path;
    }
});

error_reporting(E_ALL);
ini_set('display_errors', '0'); // خطاها هرگز مستقیم به خروجی کاربر نمایش داده نمی‌شوند (امنیت)

/**
 * @return array|null کانفیگ برنامه یا null اگر نصب نشده باشد
 */
function app_config()
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }
    if (!is_file(APP_CONFIG_FILE) || !is_file(APP_INSTALL_LOCK)) {
        return null;
    }
    $config = require APP_CONFIG_FILE;
    return $config;
}

function app_is_installed()
{
    return app_config() !== null;
}

$__cfg = app_config();
if ($__cfg !== null) {
    date_default_timezone_set($__cfg['app']['timezone'] ?? 'Asia/Tehran');
    ini_set('display_errors', $__cfg['app']['debug'] ? '1' : '0');
    error_reporting($__cfg['app']['debug'] ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_NOTICE));
}

// --- نشست امن ---
if (session_status() === PHP_SESSION_NONE) {
    $sessionDir = APP_ROOT . '/storage/private/sessions';
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');

    $cookieParams = [
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ];

    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params($cookieParams);
    } else {
        // سازگاری با PHP < 7.3 که آرگومان آرایه‌ای samesite را نمی‌پذیرد
        session_set_cookie_params(0, '/; samesite=Lax', '', $isHttps, true);
    }
    session_name('hzf_session');
    session_start();
}

function base_path($path = '')
{
    return APP_ROOT . ($path ? '/' . ltrim($path, '/') : '');
}

function storage_path($path = '')
{
    return base_path('storage' . ($path ? '/' . ltrim($path, '/') : ''));
}
