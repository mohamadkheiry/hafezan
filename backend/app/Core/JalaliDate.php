<?php

namespace App\Core;

/**
 * تبدیل تاریخ میلادی <-> شمسی بدون هیچ افزونه/کتابخانه خارجی.
 * تمام تاریخ‌ها در دیتابیس به صورت میلادی (استاندارد) ذخیره می‌شوند؛
 * این کلاس فقط برای نمایش/دریافت ورودی شمسی در لایه UI استفاده می‌شود.
 */
class JalaliDate
{
    public static function gregorianToJalali($gy, $gm, $gd)
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $jy = ($gy <= 1600) ? 0 : 979;
        $gy -= ($gy <= 1600) ? 621 : 1600;
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = (365 * $gy) + ((int) (($gy2 + 3) / 4)) - ((int) (($gy2 + 99) / 100))
            + ((int) (($gy2 + 399) / 400)) - 80 + $gd + $gDaysInMonth[$gm - 1];

        $jy += 33 * ((int) ($days / 12053));
        $days %= 12053;
        $jy += 4 * ((int) ($days / 1461));
        $days %= 1461;

        if ($days > 365) {
            $jy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + (int) ($days / 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + (int) (($days - 186) / 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    public static function jalaliToGregorian($jy, $jm, $jd)
    {
        $gy = ($jy <= 979) ? 621 : 1600;
        $jy -= ($jy <= 979) ? 0 : 979;
        $days = (365 * $jy) + ((int) ($jy / 33)) * 8 + ((int) ((($jy % 33) + 3) / 4)) + 78 + $jd
            + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

        $gy += 400 * ((int) ($days / 146097));
        $days %= 146097;

        if ($days > 36524) {
            $days--;
            $gy += 100 * ((int) ($days / 36524));
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * ((int) ($days / 1461));
        $days %= 1461;

        if ($days > 365) {
            $gy += (int) (($days - 1) / 365);
            $days = ($days - 1) % 365;
        }

        $gd = $days + 1;
        $isLeap = ($gy % 4 === 0 && ($gy % 100 !== 0 || $gy % 400 === 0));
        $gDaysInMonth = [0, 31, $isLeap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];

        $gm = 0;
        for ($i = 1; $i <= 12; $i++) {
            if ($gd <= $gDaysInMonth[$i]) {
                $gm = $i;
                break;
            }
            $gd -= $gDaysInMonth[$i];
        }

        return [$gy, $gm, $gd];
    }

    /** ورودی: رشته میلادی Y-m-d -> خروجی: رشته شمسی Y/m/d */
    public static function toJalaliString($gregorianDate)
    {
        if (empty($gregorianDate)) {
            return null;
        }
        $ts = is_numeric($gregorianDate) ? $gregorianDate : strtotime($gregorianDate);
        if (!$ts) {
            return null;
        }
        [$jy, $jm, $jd] = self::gregorianToJalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
        return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    }

    /** ورودی: رشته شمسی Y/m/d یا Y-m-d -> خروجی: رشته میلادی Y-m-d */
    public static function toGregorianString($jalaliDate)
    {
        if (empty($jalaliDate)) {
            return null;
        }
        $parts = preg_split('/[\/\-]/', trim($jalaliDate));
        if (count($parts) !== 3) {
            return null;
        }
        [$jy, $jm, $jd] = array_map('intval', $parts);
        [$gy, $gm, $gd] = self::jalaliToGregorian($jy, $jm, $jd);
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }
}
