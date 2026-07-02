<?php

namespace App\Site;

use App\Core\Database;
use App\Core\Uploader;

/**
 * ساخت CSS پویا برای فونت‌های سفارشی و لوگو/رنگ‌ها در سایت عمومی.
 * @font-face ها و متغیرهای فونت هر زبان از روی تنظیمات مدیریت تولید می‌شوند.
 */
class Theme
{
    private static $cache = null;

    private static function load()
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $fonts = [];
        try {
            $rows = Database::fetchAll("SELECT * FROM `" . Database::table('custom_fonts') . "` ORDER BY created_at ASC");
            foreach ($rows as $row) {
                $url = null;
                if (!empty($row['media_file_id'])) {
                    $media = Database::fetchOne("SELECT disk_path FROM `" . Database::table('media_files') . "` WHERE id = :id", ['id' => $row['media_file_id']]);
                    if ($media) {
                        $url = Uploader::toUrl($media['disk_path']);
                    }
                }
                if ($url) {
                    $fonts[] = ['family' => $row['css_family'], 'url' => $url, 'format' => $row['format']];
                }
            }
        } catch (\Throwable $e) {
            // جدول custom_fonts ممکن است هنوز مهاجرت نشده باشد؛ بی‌خطر ادامه بده
        }

        $settings = ContentRepo::siteSettings([
            'font_family_default', 'font_family_fa', 'font_family_en', 'font_family_ar', 'persian_numerals',
        ]);

        self::$cache = ['fonts' => $fonts, 'settings' => $settings];
        return self::$cache;
    }

    public static function personalNumeralsEnabled()
    {
        $data = self::load();
        return ($data['settings']['persian_numerals'] ?? '1') !== '0';
    }

    private static function formatKeyword($format)
    {
        switch (strtolower($format)) {
            case 'woff2': return 'woff2';
            case 'woff': return 'woff';
            case 'ttf': return 'truetype';
            case 'otf': return 'opentype';
            default: return 'woff2';
        }
    }

    public static function styleTag($locale)
    {
        $data = self::load();
        $fonts = $data['fonts'];
        $s = $data['settings'];

        $css = '';
        foreach ($fonts as $font) {
            $fmt = self::formatKeyword($font['format']);
            $css .= "@font-face{font-family:'" . addslashes($font['family']) . "';"
                . "src:url('" . htmlspecialchars($font['url'], ENT_QUOTES) . "') format('$fmt');"
                . "font-display:swap;font-weight:normal;font-style:normal;}\n";
        }

        // پشته‌ی فونت پیش‌فرض: ترجیح B Nazanin سپس B Yekan سپس جایگزین‌های امن سیستمی
        $fallback = '"B Nazanin","B Yekan","Vazirmatn","Tahoma","Segoe UI",system-ui,sans-serif';
        $default = !empty($s['font_family_default']) ? '"' . addslashes($s['font_family_default']) . '",' . $fallback : $fallback;
        $fa = !empty($s['font_family_fa']) ? '"' . addslashes($s['font_family_fa']) . '",' . $default : $default;
        $en = !empty($s['font_family_en']) ? '"' . addslashes($s['font_family_en']) . '","Segoe UI",system-ui,sans-serif' : '"Segoe UI",system-ui,-apple-system,sans-serif';
        $ar = !empty($s['font_family_ar']) ? '"' . addslashes($s['font_family_ar']) . '",' . $default : $default;

        $active = $locale === 'en' ? $en : ($locale === 'ar' ? $ar : $fa);

        $css .= ":root{--font-base:$active;--font-fa:$fa;--font-en:$en;--font-ar:$ar;}\n";
        $css .= "body{font-family:var(--font-base);}\n";
        $css .= "[lang='fa']{font-family:var(--font-fa);}[lang='en']{font-family:var(--font-en);}[lang='ar']{font-family:var(--font-ar);}\n";

        return "<style id=\"theme-fonts\">\n" . $css . "</style>";
    }
}
