<?php

namespace App\Core;

/**
 * دریافت امن تصویر از یک URL خارجی («لینک تصویر» در فرم‌های خبر/اطلاعیه/رویداد/مقاله)
 * تا کاربر بتواند به‌جای آپلود از سیستم خودش، صرفاً آدرس تصویر را وارد کند.
 *
 * محافظت‌ها (چون این یک درخواست خروجی سرور به آدرسی است که کاربر تعیین می‌کند - ریسک SSRF):
 * - فقط http/https مجاز است.
 * - قبل از درخواست، IP میزبان resolve و در برابر بازه‌های خصوصی/لوکال/متادیتای ابری بررسی می‌شود.
 * - محدودیت حجم و زمان دانلود.
 * - Content-Type واقعی پاسخ باید image/jpeg|png|webp باشد (نه فقط پسوند URL).
 */
class RemoteImageFetcher
{
    const MAX_BYTES = 8 * 1024 * 1024;
    const TIMEOUT_SECONDS = 12;
    const ALLOWED_MIME = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * @return array ['ok'=>bool, 'error'=>?string, 'binary'=>?string, 'ext'=>?string, 'mime'=>?string]
     */
    public static function fetch($url)
    {
        $url = trim((string) $url);
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return ['ok' => false, 'error' => 'آدرس تصویر نامعتبر است.'];
        }

        $guardError = self::guardAgainstPrivateNetwork($parts['host']);
        if ($guardError) {
            return ['ok' => false, 'error' => $guardError];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'HazefanCMS-ImageFetcher/1.0',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // جلوگیری از دانلود فایل‌های بیش‌ازحد بزرگ حتی اگر سرور مقصد Content-Length ندهد
            CURLOPT_BUFFERSIZE => 16384,
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($res, $downloadSize, $downloaded) {
                return $downloaded > self::MAX_BYTES ? 1 : 0;
            },
        ]);

        $body = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($body === false) {
            return ['ok' => false, 'error' => 'دریافت تصویر از این آدرس ناموفق بود (' . $error . ').'];
        }
        if ($httpCode !== 200) {
            return ['ok' => false, 'error' => 'سرور مقصد پاسخ موفق برنگرداند (کد ' . $httpCode . ').'];
        }
        if (strlen($body) > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'حجم تصویر بیشتر از حد مجاز (۸ مگابایت) است.'];
        }

        // اعتماد به Content-Type هدر کافی نیست؛ نوع واقعی محتوا را هم بررسی کن
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $realMime = finfo_buffer($finfo, $body);
        finfo_close($finfo);

        $mime = isset(self::ALLOWED_MIME[$realMime]) ? $realMime : null;
        if (!$mime) {
            return ['ok' => false, 'error' => 'محتوای این آدرس یک تصویر مجاز (jpg/png/webp) نیست.'];
        }

        return ['ok' => true, 'binary' => $body, 'mime' => $mime, 'ext' => self::ALLOWED_MIME[$mime]];
    }

    private static function guardAgainstPrivateNetwork($host)
    {
        // اگر host خودش یک IP است، مستقیم بررسی کن؛ وگرنه resolve کن (چند IP ممکن است برگردد)
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (empty($ips)) {
            return 'امکان یافتن آدرس این میزبان وجود نداشت.';
        }
        foreach ($ips as $ip) {
            if (self::isPrivateOrReservedIp($ip)) {
                return 'دسترسی به این آدرس مجاز نیست.';
            }
        }
        return null;
    }

    private static function isPrivateOrReservedIp($ip)
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        // FILTER_FLAG_NO_PRIV_RANGE + NO_RES_RANGE به‌طور جامع شبکه‌های خصوصی/loopback/link-local
        // (شامل 127.*, 10.*, 172.16-31.*, 192.168.*, 169.254.* از جمله متادیتای ابری، و معادل IPv6) را رد می‌کند.
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
