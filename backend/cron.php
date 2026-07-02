<?php
/**
 * نقطه‌ی ورود HTTP برای اجرای صف کارهای هوش مصنوعی — برای هاست‌هایی که Cron آن‌ها
 * فقط می‌تواند یک URL را فراخوانی کند (به‌جای اجرای مستقیم دستور php).
 *
 * نمونه‌ی دستور Cron در cPanel:
 *   curl -s "https://yourdomain.com/cron.php?token=YOUR_SECRET_TOKEN" > /dev/null
 *
 * دسترسی فقط با توکن امنیتی (که در زمان نصب تولید و در کانفیگ ذخیره می‌شود) مجاز است.
 */

require __DIR__ . '/app/bootstrap.php';

use App\Core\Database;
use App\Services\AiJobRunner;

header('Content-Type: text/plain; charset=utf-8');

$config = app_config();
if ($config === null) {
    http_response_code(503);
    echo 'not_installed';
    exit;
}

$expected = $config['app']['cron_token'] ?? '';
$provided = isset($_GET['token']) ? (string) $_GET['token'] : '';

if ($expected === '' || !hash_equals($expected, $provided)) {
    http_response_code(403);
    echo 'forbidden';
    exit;
}

Database::boot($config['db']);
$result = AiJobRunner::run(3);

echo 'ok processed=' . $result['processed'] . ($result['skipped'] ? ' (skipped: locked)' : '') . "\n";
foreach ($result['messages'] as $msg) {
    echo $msg . "\n";
}
