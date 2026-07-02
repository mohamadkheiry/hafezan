<?php

namespace App\Site;

class Num
{
    private static $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    /** تبدیل ارقام لاتین به فارسی در صورت فعال بودن تنظیم و locale فارسی/عربی */
    public static function localize($text, $locale)
    {
        if ($text === null || $text === '') {
            return $text;
        }
        if ($locale === 'en' || !Theme::personalNumeralsEnabled()) {
            return $text;
        }
        return strtr((string) $text, [
            '0' => self::$fa[0], '1' => self::$fa[1], '2' => self::$fa[2], '3' => self::$fa[3], '4' => self::$fa[4],
            '5' => self::$fa[5], '6' => self::$fa[6], '7' => self::$fa[7], '8' => self::$fa[8], '9' => self::$fa[9],
        ]);
    }
}
