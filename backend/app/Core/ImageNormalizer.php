<?php

namespace App\Core;

/**
 * نرمال‌سازی سایز تصاویر لوگو/فاویکون با GD (بدون کتابخانه خارجی)، تا از هر
 * تصویری که مسئول تشکل آپلود کند (هر ابعاد/نسبتی)، خروجی مناسب و یکنواخت برای
 * نمایش در هدر دسکتاپ/موبایل و به‌عنوان favicon ساخته شود.
 */
class ImageNormalizer
{
    /**
     * تصویر را در صورت بزرگ‌تر بودن از قاب حداکثری کوچک می‌کند (نسبت ابعاد حفظ می‌شود،
     * بدون برش/padding) - مناسب لوگوی مستطیلی که باید در هدر جا شود.
     * @return string|null محتوای باینری PNG (با پس‌زمینه شفاف حفظ‌شده) یا null در صورت خطا
     */
    public static function fitWithin($sourcePath, $maxWidth, $maxHeight)
    {
        $img = self::load($sourcePath);
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $ratio = min($maxWidth / $w, $maxHeight / $h, 1);

        if ($ratio >= 1) {
            return self::toPngBinary($img);
        }

        $newW = max(1, (int) round($w * $ratio));
        $newH = max(1, (int) round($h * $ratio));
        $resized = self::blankCanvas($newW, $newH);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($img);

        return self::toPngBinary($resized);
    }

    /**
     * تصویر را داخل یک بوم مربعی با پس‌زمینه شفاف قرار می‌دهد (contain، بدون برش) -
     * مناسب favicon که باید همیشه مربعی باشد صرف‌نظر از نسبت ابعاد لوگوی اصلی.
     * @return string|null محتوای باینری PNG
     */
    public static function fitSquare($sourcePath, $size = 256)
    {
        $img = self::load($sourcePath);
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $ratio = min($size / $w, $size / $h, 1);
        $newW = max(1, (int) round($w * $ratio));
        $newH = max(1, (int) round($h * $ratio));

        $resized = self::blankCanvas($newW, $newH);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $w, $h);
        imagedestroy($img);

        $canvas = self::blankCanvas($size, $size);
        $x = (int) round(($size - $newW) / 2);
        $y = (int) round(($size - $newH) / 2);
        imagecopy($canvas, $resized, $x, $y, 0, 0, $newW, $newH);
        imagedestroy($resized);

        return self::toPngBinary($canvas);
    }

    private static function blankCanvas($w, $h)
    {
        $canvas = imagecreatetruecolor($w, $h);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $transparent);
        return $canvas;
    }

    private static function load($path)
    {
        if (!is_file($path)) {
            return null;
        }
        $info = @getimagesize($path);
        if (!$info) {
            return null;
        }
        $img = null;
        switch ($info['mime']) {
            case 'image/jpeg':
                $img = @imagecreatefromjpeg($path);
                break;
            case 'image/png':
                $img = @imagecreatefrompng($path);
                break;
            case 'image/webp':
                $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
                break;
        }
        if ($img) {
            imagesavealpha($img, true);
        }
        return $img ?: null;
    }

    private static function toPngBinary($img)
    {
        ob_start();
        imagepng($img);
        $data = ob_get_clean();
        imagedestroy($img);
        return $data;
    }
}
