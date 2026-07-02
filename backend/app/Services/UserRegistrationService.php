<?php

namespace App\Services;

use App\Core\AuditLogger;
use App\Core\Database;
use App\Core\IranValidation;
use App\Core\JalaliDate;
use App\Core\Notifier;
use App\Core\PasswordHasher;
use App\Core\QueryBuilder;
use App\Core\Uploader;
use App\Core\Validator;

/**
 * منطق مشترک ثبت‌نام کاربر - هم برای ثبت‌نام خودکار (RegistrationController)
 * و هم برای ایجاد کاربر توسط مدیر/مربی/مسئول شعبه (UserController) استفاده می‌شود.
 */
class UserRegistrationService
{
    /**
     * @param array $input داده‌های فرم
     * @param array|null $tajweedFile آرایه $_FILES['tajweed_audio'] یا null
     * @param array $options ['self_registration'=>bool, 'creator_id'=>?int, 'status'=>'pending|approved', 'role_slugs'=>['quran_learner']]
     * @return array ['ok'=>bool, 'errors'=>[], 'user_id'=>?int]
     */
    public static function register(array $input, $tajweedFile, array $options)
    {
        $selfRegistration = $options['self_registration'] ?? false;
        $nationality = ($input['nationality'] ?? 'iranian') === 'non_iranian' ? 'non_iranian' : 'iranian';

        $rules = [
            'username' => 'required|string|max:30|regex:/^[a-zA-Z0-9_.]{4,30}$/|unique:users,username',
            'password' => 'required|string|min:8|confirmed',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'mobile' => 'required|regex:/^[0-9+]{8,15}$/|unique:users,mobile',
            'nationality' => 'required|in:iranian,non_iranian',
            'branch_id' => 'required|integer|exists:branches,id',
            'gender' => 'nullable|in:male,female',
            'marital_status' => 'nullable|in:single,married',
            'address' => 'nullable|string|max:500',
            'father_name' => 'nullable|string|max:100',
            'education' => 'nullable|string|max:150',
            'residence_place' => 'nullable|string|max:150',
            'memorization_background' => 'nullable|string',
        ];
        $labels = [
            'username' => 'نام کاربری', 'password' => 'رمز عبور', 'first_name' => 'نام', 'last_name' => 'نام خانوادگی',
            'mobile' => 'شماره موبایل', 'nationality' => 'ملیت', 'branch_id' => 'شعبه',
        ];

        $validator = Validator::make($input, $rules, $labels);
        if ($validator->fails()) {
            return ['ok' => false, 'errors' => $validator->errors()];
        }

        $errors = [];
        if ($nationality === 'iranian') {
            if (empty($input['national_id']) || !IranValidation::isValidNationalId($input['national_id'])) {
                $errors['national_id'] = ['کد ملی وارد شده معتبر نیست.'];
            }
        } else {
            if (empty($input['fida_code']) || !IranValidation::isValidFidaCode($input['fida_code'])) {
                $errors['fida_code'] = ['کد فیدا الزامی است.'];
            }
        }

        $strengthErrors = PasswordHasher::validateStrength($input['password']);
        if (!empty($strengthErrors)) {
            $errors['password'] = array_merge($errors['password'] ?? [], $strengthErrors);
        }

        $tajweedMediaId = null;
        if ($tajweedFile && !empty($tajweedFile['name'])) {
            $uploadResult = Uploader::handle($tajweedFile, 'tajweed', null);
            if (!$uploadResult['ok']) {
                $errors['tajweed_audio'] = [$uploadResult['error']];
            } else {
                $tajweedMediaId = $uploadResult['media']['id'];
            }
        } elseif ($selfRegistration) {
            $errors['tajweed_audio'] = ['بارگذاری فایل صوتی تجوید برای ثبت‌نام الزامی است.'];
        }

        $birthDate = null;
        if (!empty($input['birth_date'])) {
            $raw = trim($input['birth_date']);
            $birthDate = (strpos($raw, '/') !== false) ? JalaliDate::toGregorianString($raw) : $raw;
        }

        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $usersTable = Database::table('users');
        $status = $options['status'] ?? 'pending';

        $userId = QueryBuilder::insert($usersTable, [
            'username' => $input['username'],
            'password_hash' => PasswordHasher::hash($input['password']),
            'first_name' => $input['first_name'],
            'last_name' => $input['last_name'],
            'mobile' => $input['mobile'],
            'national_id' => $nationality === 'iranian' ? $input['national_id'] : null,
            'fida_code' => $nationality === 'non_iranian' ? $input['fida_code'] : null,
            'nationality' => $nationality,
            'gender' => $input['gender'] ?? null,
            'father_name' => $input['father_name'] ?? null,
            'birth_date' => $birthDate,
            'marital_status' => $input['marital_status'] ?? null,
            'education' => $input['education'] ?? null,
            'residence_place' => $input['residence_place'] ?? null,
            'address' => $input['address'] ?? null,
            'social_links' => isset($input['social_links']) ? json_encode($input['social_links'], JSON_UNESCAPED_UNICODE) : null,
            'memorization_background' => $input['memorization_background'] ?? null,
            'tajweed_audio_media_id' => $tajweedMediaId,
            'branch_id' => $input['branch_id'],
            'status' => $status,
            'registered_by' => $options['creator_id'] ?? null,
            'password_changed_at' => date('Y-m-d H:i:s'),
        ]);

        $rolesTable = Database::table('roles');
        $userRolesTable = Database::table('user_roles');
        $roleSlugs = $options['role_slugs'] ?? ['quran_learner'];
        $firstRoleId = null;
        foreach ($roleSlugs as $slug) {
            $role = Database::fetchOne("SELECT id FROM `$rolesTable` WHERE slug = :s", ['s' => $slug]);
            if ($role) {
                Database::query("INSERT INTO `$userRolesTable` (user_id, role_id) VALUES (:u, :r)", ['u' => $userId, 'r' => $role['id']]);
                $firstRoleId = $firstRoleId ?? $role['id'];
            }
        }
        if ($firstRoleId) {
            Database::query("UPDATE `$usersTable` SET active_role_id = :r WHERE id = :u", ['r' => $firstRoleId, 'u' => $userId]);
        }

        AuditLogger::log(
            $selfRegistration ? 'user.register_self' : 'user.register_by_admin',
            'user',
            $userId,
            null,
            ['username' => $input['username'], 'status' => $status],
            $input['branch_id']
        );

        if ($status === 'pending') {
            Notifier::sendToRole('branch_manager', 'ثبت‌نام جدید در انتظار تایید', $input['first_name'] . ' ' . $input['last_name'] . ' ثبت‌نام کرده و منتظر تایید است.', 'registration_pending', 'user', $userId, $input['branch_id']);
            Notifier::sendToRole('organization_manager', 'ثبت‌نام جدید در انتظار تایید', $input['first_name'] . ' ' . $input['last_name'] . ' ثبت‌نام کرده و منتظر تایید است.', 'registration_pending', 'user', $userId);
        }

        return ['ok' => true, 'user_id' => $userId];
    }
}
