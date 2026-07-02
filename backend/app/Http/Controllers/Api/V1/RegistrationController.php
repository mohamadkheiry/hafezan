<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Captcha;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\UserRegistrationService;

class RegistrationController extends Controller
{
    /** ثبت‌نام خودکار عمومی - فایل صوتی تجوید الزامی است */
    public function selfRegister(Request $request)
    {
        if (CaptchaController::isEnabled()) {
            if (!Captcha::verify($request->input('captcha_token'), $request->input('captcha'))) {
                Response::error('کد امنیتی (کپچا) اشتباه است یا منقضی شده. لطفا دوباره تلاش کنید.', 422, ['captcha' => ['کد امنیتی اشتباه است.']], 'captcha_failed');
            }
        }

        $input = $request->all();
        if (isset($input['social_links']) && is_string($input['social_links'])) {
            $decoded = json_decode($input['social_links'], true);
            $input['social_links'] = is_array($decoded) ? $decoded : null;
        }

        $result = UserRegistrationService::register($input, $request->file('tajweed_audio'), [
            'self_registration' => true,
            'creator_id' => null,
            'status' => 'pending',
            'role_slugs' => ['quran_learner'],
        ]);

        if (!$result['ok']) {
            Response::error('اطلاعات ثبت‌نام نامعتبر است.', 422, $result['errors']);
        }

        Response::success(['user_id' => $result['user_id']], 'ثبت‌نام شما با موفقیت انجام شد و در انتظار تایید مسئول شعبه/تشکل است.', 201);
    }
}
