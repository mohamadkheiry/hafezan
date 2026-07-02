<?php

namespace App\Core;

/**
 * کپچای تصویری خودمیزبان بر پایه‌ی GD (بدون هیچ سرویس/کلید خارجی).
 * پاسخ در نشست سرور نگهداری می‌شود؛ به همین دلیل روی هاست اشتراکی cPanel آفلاین کار می‌کند.
 */
class Captcha
{
    const SESSION_KEY = '_captcha_store';
    const MAX_STORE = 8;

    /**
     * تولید یک چالش جدید و بازگرداندن token + تصویر به‌صورت data URI.
     * @return array ['token' => string, 'image' => 'data:image/png;base64,...']
     */
    public static function generate()
    {
        $code = self::randomCode(5);
        $token = bin2hex(random_bytes(16));

        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        // محدودسازی تعداد چالش‌های هم‌زمان تا حافظه‌ی نشست پر نشود
        if (count($_SESSION[self::SESSION_KEY]) >= self::MAX_STORE) {
            $_SESSION[self::SESSION_KEY] = array_slice($_SESSION[self::SESSION_KEY], -self::MAX_STORE + 1, null, true);
        }
        $_SESSION[self::SESSION_KEY][$token] = [
            'code' => strtolower($code),
            'expires' => time() + 300,
        ];

        return ['token' => $token, 'image' => self::render($code)];
    }

    public static function verify($token, $answer)
    {
        if (empty($token) || $answer === null || $answer === '') {
            return false;
        }
        $store = $_SESSION[self::SESSION_KEY] ?? [];
        if (!isset($store[$token])) {
            return false;
        }
        $challenge = $store[$token];
        // چالش پس از یک‌بار بررسی مصرف می‌شود (جلوگیری از استفاده مجدد)
        unset($_SESSION[self::SESSION_KEY][$token]);

        if (time() > $challenge['expires']) {
            return false;
        }
        return hash_equals($challenge['code'], strtolower(trim((string) $answer)));
    }

    public static function isAvailable()
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagepng');
    }

    private static function randomCode($length)
    {
        // حذف کاراکترهای مبهم (0,O,1,I,l) برای خوانایی بهتر
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $code;
    }

    private static function render($code)
    {
        $width = 150;
        $height = 52;
        $img = imagecreatetruecolor($width, $height);

        $bg = imagecolorallocate($img, 251, 250, 247);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);

        // نویز پس‌زمینه: خطوط کم‌رنگ
        for ($i = 0; $i < 6; $i++) {
            $lineColor = imagecolorallocate($img, random_int(200, 230), random_int(200, 230), random_int(200, 230));
            imageline($img, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), $lineColor);
        }
        // نقاط نویز
        for ($i = 0; $i < 250; $i++) {
            $dotColor = imagecolorallocate($img, random_int(180, 230), random_int(180, 230), random_int(180, 230));
            imagesetpixel($img, random_int(0, $width), random_int(0, $height), $dotColor);
        }

        $len = strlen($code);
        $x = 16;
        for ($i = 0; $i < $len; $i++) {
            $textColor = imagecolorallocate($img, random_int(12, 90), random_int(60, 120), random_int(50, 90));
            $size = 5; // بزرگ‌ترین فونت داخلی GD
            $y = random_int(12, 26);
            // چاپ کاراکتر با کمی جابه‌جایی عمودی
            imagestring($img, $size, $x, $y, $code[$i], $textColor);
            $x += 26;
        }

        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,' . base64_encode($data);
    }
}
