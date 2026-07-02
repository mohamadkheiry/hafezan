<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\Captcha;
use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Notifier;
use App\Core\PasswordHasher;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

class AuthController extends Controller
{
    public function csrfToken(Request $request)
    {
        Response::success(['csrf_token' => Csrf::token()]);
    }

    public function login(Request $request)
    {
        $data = $this->validate($request, [
            'username' => 'required|string',
            'password' => 'required|string',
        ], ['username' => 'نام کاربری', 'password' => 'رمز عبور']);

        if (CaptchaController::isEnabled()) {
            if (!Captcha::verify($request->input('captcha_token'), $request->input('captcha'))) {
                Response::error('کد امنیتی (کپچا) اشتباه است یا منقضی شده. لطفا دوباره تلاش کنید.', 422, ['captcha' => ['کد امنیتی اشتباه است.']], 'captcha_failed');
            }
        }

        $ip = $request->ip();
        $username = $data['username'];

        if (RateLimiter::isLocked($username, $ip)) {
            $seconds = RateLimiter::remainingLockSeconds($username, $ip);
            $minutes = max(1, (int) ceil($seconds / 60));
            Response::error("به دلیل تلاش‌های ناموفق زیاد، ورود موقتا مسدود شده است. لطفا $minutes دقیقه دیگر تلاش کنید.", 429, [], 'rate_limited');
        }

        $result = Auth::attempt($username, $data['password']);

        RateLimiter::recordAttempt($username, $ip, $result['ok']);

        if (!$result['ok']) {
            AuditLogger::log('auth.login_failed', 'user', $result['user']['id'] ?? null, null, ['username' => $username]);
            if ($result['error'] === 'rejected') {
                Response::error('ثبت‌نام شما رد شده است. برای اطلاعات بیشتر با مسئول شعبه یا تشکل تماس بگیرید.', 403, [], 'rejected');
            }
            if ($result['error'] === 'inactive') {
                Response::error('حساب کاربری شما غیرفعال شده است.', 403, [], 'inactive');
            }
            Response::error('نام کاربری یا رمز عبور اشتباه است.', 401, [], 'invalid_credentials');
        }

        AuditLogger::log('auth.login_success', 'user', $result['user']['id']);

        $user = $result['user'];
        Response::success([
            'user' => $this->publicUser($user),
            'pending_approval' => $user['status'] === 'pending',
            'force_password_change' => (bool) $user['force_password_change'],
        ], 'ورود موفق بود.');
    }

    public function logout(Request $request)
    {
        AuditLogger::log('auth.logout', 'user', Auth::id());
        Auth::logout();
        Response::success(null, 'خروج با موفقیت انجام شد.');
    }

    public function me(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            Response::error('نشست شما منقضی شده است.', 401, [], 'unauthenticated');
        }
        Response::success([
            'user' => $this->publicUser($user),
            'pending_approval' => $user['status'] === 'pending',
            'force_password_change' => (bool) $user['force_password_change'],
        ]);
    }

    public function switchRole(Request $request)
    {
        $data = $this->validate($request, ['role_id' => 'required|integer']);
        $user = $this->requireUser();

        if (!Auth::switchActiveRole($user['id'], $data['role_id'])) {
            Response::error('این نقش به شما اختصاص داده نشده است.', 422, [], 'invalid_role');
        }
        AuditLogger::log('auth.switch_role', 'user', $user['id'], ['from' => $user['active_role_id']], ['to' => $data['role_id']]);
        Response::success(['user' => $this->publicUser(Auth::user(true))], 'نقش فعال تغییر کرد.');
    }

    public function changePassword(Request $request)
    {
        $user = $this->requireUser();
        $data = $this->validate($request, [
            'current_password' => 'required|string',
            'password' => 'required|string|confirmed',
        ], ['current_password' => 'رمز عبور فعلی', 'password' => 'رمز عبور جدید']);

        $usersTable = Database::table('users');
        $row = Database::fetchOne("SELECT password_hash FROM `$usersTable` WHERE id = :id", ['id' => $user['id']]);
        if (!PasswordHasher::verify($data['current_password'], $row['password_hash'])) {
            Response::error('رمز عبور فعلی اشتباه است.', 422, ['current_password' => ['رمز عبور فعلی اشتباه است.']]);
        }
        $strengthErrors = PasswordHasher::validateStrength($data['password']);
        if (!empty($strengthErrors)) {
            Response::error('رمز عبور جدید ضعیف است.', 422, ['password' => $strengthErrors]);
        }

        Database::query(
            "UPDATE `$usersTable` SET password_hash = :h, password_changed_at = NOW(), force_password_change = 0 WHERE id = :id",
            ['h' => PasswordHasher::hash($data['password']), 'id' => $user['id']]
        );
        AuditLogger::log('auth.password_changed', 'user', $user['id']);
        Notifier::send($user['id'], 'رمز عبور تغییر کرد', 'رمز عبور حساب کاربری شما با موفقیت تغییر یافت.', 'password_changed');

        Response::success(null, 'رمز عبور با موفقیت تغییر کرد.');
    }

    private function publicUser(array $user)
    {
        return [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'mobile' => $user['mobile'],
            'branch_id' => $user['branch_id'] !== null ? (int) $user['branch_id'] : null,
            'status' => $user['status'],
            'active_role_id' => $user['active_role_id'] !== null ? (int) $user['active_role_id'] : null,
            'roles' => $user['roles'],
            'permissions' => $user['permissions'],
        ];
    }
}
