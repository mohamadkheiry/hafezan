<?php

namespace App\Services;

use App\Core\Database;

/**
 * اجرای صف کارهای تولید محتوای هوش مصنوعی.
 * توسط هر دو مسیر CLI (cron/run_ai_jobs.php) و HTTP توکن‌دار (cron.php) استفاده می‌شود.
 * با flock از اجرای هم‌زمان (overlap) جلوگیری می‌کند.
 *
 * @return array ['processed' => int, 'skipped' => bool, 'messages' => string[]]
 */
class AiJobRunner
{
    public static function run($batchSize = 3)
    {
        $messages = [];

        $lockDir = storage_path('private/cache');
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lockFile = $lockDir . '/ai_jobs.lock';
        $lockHandle = fopen($lockFile, 'c');
        if (!$lockHandle) {
            return ['processed' => 0, 'skipped' => true, 'messages' => ['امکان ایجاد فایل قفل وجود ندارد.']];
        }
        if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
            fclose($lockHandle);
            return ['processed' => 0, 'skipped' => true, 'messages' => ['اجرای دیگری در حال پردازش است.']];
        }

        $processed = 0;
        try {
            $jobsTable = Database::table('ai_generation_jobs');
            $pendingJobs = Database::fetchAll(
                "SELECT id FROM `$jobsTable` WHERE status = 'pending' ORDER BY created_at ASC LIMIT " . (int) $batchSize
            );

            foreach ($pendingJobs as $job) {
                try {
                    AiArticleGenerationService::process((int) $job['id']);
                    $processed++;
                    $messages[] = 'Job #' . $job['id'] . ' پردازش شد.';
                } catch (\Throwable $e) {
                    $messages[] = 'Job #' . $job['id'] . ' خطا: ' . $e->getMessage();
                }
            }
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }

        return ['processed' => $processed, 'skipped' => false, 'messages' => $messages];
    }
}
