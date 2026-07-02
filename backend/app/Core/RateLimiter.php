<?php

namespace App\Core;

/**
 * محدودسازی نرخ تلاش برای ورود، بر پایه جدول login_attempts (بدون نیاز به Redis).
 */
class RateLimiter
{
    const MAX_ATTEMPTS = 5;
    const LOCK_MINUTES = 15;

    public static function recordAttempt($username, $ip, $success)
    {
        $table = Database::table('login_attempts');
        Database::query(
            "INSERT INTO `$table` (username, ip_address, success) VALUES (:u, :ip, :s)",
            ['u' => $username, 'ip' => $ip, 's' => $success ? 1 : 0]
        );
    }

    public static function isLocked($username, $ip)
    {
        $table = Database::table('login_attempts');
        $sql = "SELECT COUNT(*) AS c FROM `$table`
                WHERE (username = :u OR ip_address = :ip)
                  AND success = 0
                  AND created_at >= DATE_SUB(NOW(), INTERVAL :m MINUTE)";
        $row = Database::fetchOne($sql, ['u' => $username, 'ip' => $ip, 'm' => self::LOCK_MINUTES]);
        return ((int) ($row['c'] ?? 0)) >= self::MAX_ATTEMPTS;
    }

    public static function remainingLockSeconds($username, $ip)
    {
        $table = Database::table('login_attempts');
        $sql = "SELECT MAX(created_at) AS last_at FROM `$table`
                WHERE (username = :u OR ip_address = :ip) AND success = 0
                  AND created_at >= DATE_SUB(NOW(), INTERVAL :m MINUTE)";
        $row = Database::fetchOne($sql, ['u' => $username, 'ip' => $ip, 'm' => self::LOCK_MINUTES]);
        if (empty($row['last_at'])) {
            return 0;
        }
        $lastAttempt = strtotime($row['last_at']);
        $unlockAt = $lastAttempt + self::LOCK_MINUTES * 60;
        return max(0, $unlockAt - time());
    }

    public static function clearAttempts($username, $ip)
    {
        // موفقیت در ورود، رکورد جدید success=1 ثبت می‌شود؛ رکوردهای قبلی برای آنالیز/آدیت باقی می‌مانند.
    }
}
