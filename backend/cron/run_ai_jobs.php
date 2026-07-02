<?php
/**
 * Worker پردازش صف تولید محتوای هوش مصنوعی (حالت CLI).
 *
 * این اسکریپت باید به صورت یک cPanel Cron Job ثبت شود (مثلاً هر ۵ دقیقه یک‌بار):
 *   php /home/USER/path-to-backend/cron/run_ai_jobs.php
 *
 * این فایل عمداً فقط از طریق CLI قابل اجراست؛ درخواست HTTP به آن همیشه رد می‌شود.
 * برای اجرای مبتنی بر HTTP (وقتی cron شما فقط می‌تواند یک URL را صدا بزند) از
 * فایل cron.php در ریشه‌ی برنامه با توکن امنیتی استفاده کنید.
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo 'Forbidden: این اسکریپت فقط از طریق خط فرمان (CLI) قابل اجراست.';
    exit(1);
}

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Services\AiJobRunner;

$config = app_config();
if ($config === null) {
    fwrite(STDERR, 'برنامه هنوز نصب نشده است.' . PHP_EOL);
    exit(1);
}

Database::boot($config['db']);

$result = AiJobRunner::run(3);
foreach ($result['messages'] as $msg) {
    fwrite(STDOUT, $msg . PHP_EOL);
}
exit(0);
