<?php

namespace App\Core;

class IranValidation
{
    /** الگوریتم استاندارد اعتبارسنجی کد ملی ایرانی (چک‌سام رقم دهم) */
    public static function isValidNationalId($code)
    {
        $code = trim((string) $code);
        if (!preg_match('/^\d{10}$/', $code)) {
            return false;
        }
        // رد کردن کدهای تکراری ساده مثل 0000000000
        if (preg_match('/^(\d)\1{9}$/', $code)) {
            return false;
        }
        $check = (int) $code[9];
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += ((int) $code[$i]) * (10 - $i);
        }
        $remainder = $sum % 11;
        if ($remainder < 2) {
            return $check === $remainder;
        }
        return $check === (11 - $remainder);
    }

    public static function isValidFidaCode($code)
    {
        $code = trim((string) $code);
        return $code !== '' && mb_strlen($code) <= 50;
    }
}
