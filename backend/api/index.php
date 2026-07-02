<?php

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

if (!app_is_installed()) {
    Response::error('برنامه هنوز نصب نشده است. لطفا نصاب را اجرا کنید.', 503, [], 'not_installed');
}

try {
    Database::boot(app_config()['db']);
} catch (\Throwable $e) {
    error_log('[DB BOOT ERROR] ' . $e->getMessage());
    Response::error('خطا در اتصال به پایگاه داده.', 500);
}

$router = new Router();
require base_path('routes/api.php');

try {
    $router->dispatch(new Request());
} catch (\Throwable $e) {
    $logFile = storage_path('private/logs/app-' . date('Y-m-d') . '.log');
    @file_put_contents($logFile, '[' . date('c') . '] ' . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n\n", FILE_APPEND);
    $debug = app_config()['app']['debug'] ?? false;
    Response::error($debug ? $e->getMessage() : 'خطای داخلی سرور رخ داد.', 500);
}
