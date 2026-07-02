<?php

require __DIR__ . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

if (!app_is_installed()) {
    header('Location: /installer/');
    exit;
}

try {
    Database::boot(app_config()['db']);
} catch (\Throwable $e) {
    error_log('[DB BOOT ERROR] ' . $e->getMessage());
    http_response_code(500);
    echo 'خطا در اتصال به پایگاه داده. لطفا بعدا تلاش کنید.';
    exit;
}

$router = new Router();
require base_path('routes/web.php');

try {
    $router->dispatch(new Request());
} catch (\Throwable $e) {
    $logFile = storage_path('private/logs/app-' . date('Y-m-d') . '.log');
    @file_put_contents($logFile, '[' . date('c') . '] ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n\n", FILE_APPEND);
    http_response_code(500);
    $debug = app_config()['app']['debug'] ?? false;
    echo $debug ? ('<pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>') : 'خطای داخلی سرور رخ داد.';
}
