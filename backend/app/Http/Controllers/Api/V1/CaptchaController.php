<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Captcha;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

class CaptchaController extends Controller
{
    public function show(Request $request)
    {
        if (!Captcha::isAvailable()) {
            // اگر GD در دسترس نباشد، کپچا غیرفعال تلقی می‌شود تا ورود/ثبت‌نام مسدود نشود
            Response::success(['enabled' => false, 'token' => null, 'image' => null]);
        }
        $challenge = Captcha::generate();
        Response::success([
            'enabled' => self::isEnabled(),
            'token' => $challenge['token'],
            'image' => $challenge['image'],
        ]);
    }

    public static function isEnabled()
    {
        if (!Captcha::isAvailable() || !Database::isBooted()) {
            return false;
        }
        $row = Database::fetchOne(
            "SELECT setting_value FROM `" . Database::table('site_settings') . "` WHERE setting_key = 'captcha_enabled' LIMIT 1"
        );
        // پیش‌فرض: فعال، مگر این‌که صراحتاً روی '0' تنظیم شده باشد
        return $row === null || $row['setting_value'] !== '0';
    }
}
