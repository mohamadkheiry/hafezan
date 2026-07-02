<?php

namespace App\Core;

/**
 * سازنده‌های Middleware به شکل Closure - برای اجتناب از پیچیدگی کلاس‌های جداگانه
 * با پارامتر. استفاده در routes/api.php: Mw::auth(), Mw::role('organization_manager')
 */
class Mw
{
    private static function enforceCsrfIfMutating(Request $request)
    {
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $token = $request->header('X-CSRF-Token') ?: $request->input('_csrf');
            if (!Csrf::verify($token)) {
                Response::error('نشست شما نامعتبر است، صفحه را دوباره بارگذاری کنید.', 419, [], 'csrf_mismatch');
            }
        }
    }

    /**
     * لاگین کامل + تایید‌شده بودن حساب الزامی است. همچنین برای متدهای غیر GET، توکن CSRF بررسی می‌شود
     * (فرانت‌اند باید قبل از هر درخواست، توکن را از GET /auth/csrf-token بگیرد و در هدر X-CSRF-Token بفرستد).
     */
    public static function auth()
    {
        return function (Request $request, callable $next) {
            if (!Auth::check()) {
                Response::error('ابتدا وارد حساب کاربری خود شوید.', 401, [], 'unauthenticated');
            }
            self::enforceCsrfIfMutating($request);
            $user = Auth::user();
            if ($user['status'] !== 'approved') {
                Response::error('حساب کاربری شما هنوز تایید نشده یا غیرفعال است.', 403, [], 'account_' . $user['status']);
            }
            return $next($request);
        };
    }

    /**
     * فقط ورود را الزامی می‌کند، بدون شرط تایید بودن (برای صفحه‌ی «در انتظار تایید»)
     */
    public static function authAny()
    {
        return function (Request $request, callable $next) {
            if (!Auth::check()) {
                Response::error('ابتدا وارد حساب کاربری خود شوید.', 401, [], 'unauthenticated');
            }
            self::enforceCsrfIfMutating($request);
            return $next($request);
        };
    }

    public static function role(...$roles)
    {
        return function (Request $request, callable $next) use ($roles) {
            $user = Auth::user();
            $userRoleSlugs = array_column($user['roles'] ?? [], 'slug');
            if (empty(array_intersect($roles, $userRoleSlugs))) {
                Response::error('شما اجازه دسترسی به این بخش را ندارید.', 403, [], 'forbidden');
            }
            return $next($request);
        };
    }

    public static function permission($slug)
    {
        return function (Request $request, callable $next) use ($slug) {
            if (!Auth::can($slug)) {
                Response::error('شما اجازه دسترسی به این بخش را ندارید.', 403, [], 'forbidden');
            }
            return $next($request);
        };
    }

    public static function csrf()
    {
        return function (Request $request, callable $next) {
            $token = $request->header('X-CSRF-Token') ?: $request->input('_csrf');
            if (!Csrf::verify($token)) {
                Response::error('نشست شما نامعتبر است، صفحه را دوباره بارگذاری کنید.', 419, [], 'csrf_mismatch');
            }
            return $next($request);
        };
    }
}
