<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\BranchScope;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Notifier;
use App\Core\PasswordHasher;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\SimpleXlsxWriter;
use App\Services\UserRegistrationService;

class UserController extends Controller
{
    private function baseQuery(array $user)
    {
        $qb = QueryBuilder::make(Database::table('users'));
        if (!BranchScope::isOrgManager($user)) {
            $qb->where('branch_id', BranchScope::userBranchId($user));
        }
        return $qb;
    }

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $qb = $this->baseQuery($user);

        if ($search = $request->query('search')) {
            $qb->whereRaw(
                '(`username` LIKE :s1 OR `first_name` LIKE :s2 OR `last_name` LIKE :s3 OR `mobile` LIKE :s4 OR `national_id` LIKE :s5)',
                ['s1' => "%$search%", 's2' => "%$search%", 's3' => "%$search%", 's4' => "%$search%", 's5' => "%$search%"]
            );
        }
        if ($branchId = $request->query('branch_id')) {
            BranchScope::assertCanAccessBranch($user, $branchId);
            $qb->where('branch_id', $branchId);
        }
        if ($status = $request->query('status')) {
            $qb->where('status', $status);
        }
        if ($nationality = $request->query('nationality')) {
            $qb->where('nationality', $nationality);
        }
        if ($gender = $request->query('gender')) {
            $qb->where('gender', $gender);
        }
        if ($roleSlug = $request->query('role')) {
            $rolesTable = Database::table('roles');
            $userRolesTable = Database::table('user_roles');
            $role = Database::fetchOne("SELECT id FROM `$rolesTable` WHERE slug = :s", ['s' => $roleSlug]);
            if ($role) {
                $ids = array_column(Database::fetchAll("SELECT user_id FROM `$userRolesTable` WHERE role_id = :r", ['r' => $role['id']]), 'user_id');
                $qb->whereIn('id', $ids ?: [0]);
            }
        }

        $sort = $request->query('sort', 'newest');
        $sortMap = [
            'newest' => ['created_at', 'desc'],
            'oldest' => ['created_at', 'asc'],
            'alphabetical' => ['first_name', 'asc'],
            'status' => ['status', 'asc'],
        ];
        [$col, $dir] = $sortMap[$sort] ?? $sortMap['newest'];
        $qb->orderBy($col, $dir);

        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = array_map([$this, 'presentUser'], $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function pending(Request $request)
    {
        $user = $this->requireUser();
        $qb = $this->baseQuery($user)->where('status', 'pending')->orderBy('created_at', 'asc');
        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 50));
        $result['items'] = array_map([$this, 'presentUser'], $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $user = $this->requireUser();
        $target = QueryBuilder::find(Database::table('users'), $request->param('id'));
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        $isSelf = (int) $target['id'] === (int) $user['id'];
        if (!$isSelf && !BranchScope::canAccessBranch($user, $target['branch_id'])) {
            Response::error('شما به این کاربر دسترسی ندارید.', 403);
        }
        Response::success($this->presentUser($target, true));
    }

    /** ایجاد کاربر توسط مسئول تشکل/مسئول شعبه/مربی */
    public function store(Request $request)
    {
        $creator = $this->requireUser();
        if (!Auth::hasRole('organization_manager') && !Auth::hasRole('branch_manager') && !Auth::hasRole('teacher')) {
            Response::error('شما اجازه ثبت کاربر جدید را ندارید.', 403);
        }

        $input = $request->all();
        if (!BranchScope::isOrgManager($creator) && isset($input['branch_id']) && (int) $input['branch_id'] !== BranchScope::userBranchId($creator)) {
            Response::error('فقط می‌توانید برای شعبه خودتان کاربر ثبت کنید.', 403);
        }
        if (!BranchScope::isOrgManager($creator)) {
            $input['branch_id'] = BranchScope::userBranchId($creator);
        }

        $roleSlugs = $input['role_slugs'] ?? ['quran_learner'];
        if (!is_array($roleSlugs) || empty($roleSlugs)) {
            $roleSlugs = ['quran_learner'];
        }

        $result = UserRegistrationService::register($input, $request->file('tajweed_audio'), [
            'self_registration' => false,
            'creator_id' => $creator['id'],
            'status' => $input['status'] ?? 'approved',
            'role_slugs' => $roleSlugs,
        ]);

        if (!$result['ok']) {
            Response::error('اطلاعات وارد شده نامعتبر است.', 422, $result['errors']);
        }

        Response::success(['user_id' => $result['user_id']], 'کاربر با موفقیت ایجاد شد.', 201);
    }

    public function update(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        if (!Auth::can('manage_users') && (int) $target['id'] !== (int) $actor['id']) {
            Response::error('اجازه ویرایش این کاربر را ندارید.', 403);
        }
        if (!BranchScope::canAccessBranch($actor, $target['branch_id'])) {
            Response::error('شما به این کاربر دسترسی ندارید.', 403);
        }

        $editable = ['first_name', 'last_name', 'mobile', 'address', 'gender', 'father_name', 'marital_status',
            'education', 'residence_place', 'memorization_background', 'national_id', 'fida_code'];
        $data = $request->all();
        $update = [];
        foreach ($editable as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = $data[$field];
            }
        }
        if (isset($data['social_links'])) {
            $update['social_links'] = is_array($data['social_links']) ? json_encode($data['social_links'], JSON_UNESCAPED_UNICODE) : $data['social_links'];
        }
        if (!empty($data['birth_date'])) {
            $raw = trim($data['birth_date']);
            $update['birth_date'] = (strpos($raw, '/') !== false) ? \App\Core\JalaliDate::toGregorianString($raw) : $raw;
        }
        // نام کاربری فقط توسط مسئول شعبه/تشکل قابل تغییر است
        if (isset($data['username']) && Auth::can('manage_users')) {
            $update['username'] = $data['username'];
            AuditLogger::log('user.username_changed', 'user', $id, ['username' => $target['username']], ['username' => $data['username']]);
        }
        if (empty($update)) {
            Response::success($this->presentUser(QueryBuilder::find(Database::table('users'), $id)), 'تغییری اعمال نشد.');
            return;
        }
        $update['updated_at'] = date('Y-m-d H:i:s');
        QueryBuilder::update(Database::table('users'), $id, $update);
        AuditLogger::log('user.update', 'user', $id, $target, $update, $target['branch_id']);

        Response::success($this->presentUser(QueryBuilder::find(Database::table('users'), $id)), 'اطلاعات به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        QueryBuilder::softDelete(Database::table('users'), $id);
        Auth::logoutAllSessions($id);
        AuditLogger::log('user.delete', 'user', $id, $target, null, $target['branch_id']);
        Response::success(null, 'کاربر حذف شد.');
    }

    public function restore(Request $request)
    {
        $this->requireUser();
        $id = $request->param('id');
        QueryBuilder::restore(Database::table('users'), $id);
        AuditLogger::log('user.restore', 'user', $id);
        Response::success(null, 'کاربر بازیابی شد.');
    }

    public function approve(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        QueryBuilder::update(Database::table('users'), $id, ['status' => 'approved', 'updated_at' => date('Y-m-d H:i:s')]);
        AuditLogger::log('user.approve', 'user', $id, ['status' => $target['status']], ['status' => 'approved'], $target['branch_id']);
        Notifier::send($id, 'ثبت‌نام شما تایید شد', 'حساب کاربری شما توسط مدیریت تایید شد و اکنون می‌توانید از سیستم استفاده کنید.', 'registration_approved');

        Response::success(null, 'کاربر تایید شد.');
    }

    public function reject(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        $reason = $request->input('reason', '');
        QueryBuilder::update(Database::table('users'), $id, ['status' => 'rejected', 'updated_at' => date('Y-m-d H:i:s')]);
        Auth::logoutAllSessions($id);
        AuditLogger::log('user.reject', 'user', $id, ['status' => $target['status']], ['status' => 'rejected', 'reason' => $reason], $target['branch_id']);
        Notifier::send($id, 'ثبت‌نام شما رد شد', $reason ?: 'متاسفانه ثبت‌نام شما رد شد. برای اطلاعات بیشتر با مسئول شعبه تماس بگیرید.', 'registration_rejected');

        Response::success(null, 'کاربر رد شد.');
    }

    public function deactivate(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        QueryBuilder::update(Database::table('users'), $id, ['status' => 'inactive', 'updated_at' => date('Y-m-d H:i:s')]);
        Auth::logoutAllSessions($id);
        AuditLogger::log('user.deactivate', 'user', $id, ['status' => $target['status']], ['status' => 'inactive'], $target['branch_id']);
        Notifier::send($id, 'حساب کاربری غیرفعال شد', 'حساب کاربری شما توسط مدیریت غیرفعال شد.', 'user_deactivated');

        Response::success(null, 'کاربر غیرفعال شد.');
    }

    public function activate(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        QueryBuilder::update(Database::table('users'), $id, ['status' => 'approved', 'updated_at' => date('Y-m-d H:i:s')]);
        AuditLogger::log('user.activate', 'user', $id, ['status' => $target['status']], ['status' => 'approved'], $target['branch_id']);
        Response::success(null, 'کاربر فعال شد.');
    }

    public function assignRoles(Request $request)
    {
        $actor = $this->requireUser();
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        $data = $this->validate($request, ['role_ids' => 'required']);
        $roleIds = array_map('intval', (array) $data['role_ids']);

        $userRolesTable = Database::table('user_roles');
        Database::transaction(function () use ($userRolesTable, $id, $roleIds) {
            Database::query("DELETE FROM `$userRolesTable` WHERE user_id = :id", ['id' => $id]);
            foreach ($roleIds as $roleId) {
                Database::query("INSERT INTO `$userRolesTable` (user_id, role_id) VALUES (:u, :r)", ['u' => $id, 'r' => $roleId]);
            }
        });
        if (!empty($roleIds) && !in_array((int) $target['active_role_id'], $roleIds, true)) {
            QueryBuilder::update(Database::table('users'), $id, ['active_role_id' => $roleIds[0]]);
        }

        AuditLogger::log('user.roles_changed', 'user', $id, null, ['role_ids' => $roleIds], $target['branch_id']);
        Notifier::send($id, 'نقش شما تغییر کرد', 'نقش‌های حساب کاربری شما توسط مدیریت به‌روزرسانی شد.', 'role_changed');

        Response::success($this->presentUser(QueryBuilder::find(Database::table('users'), $id), true), 'نقش‌ها به‌روزرسانی شد.');
    }

    public function changeBranch(Request $request)
    {
        $actor = $this->requireUser();
        if (!Auth::hasRole('organization_manager')) {
            Response::error('فقط مسئول تشکل می‌تواند شعبه کاربر را تغییر دهد.', 403);
        }
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        $data = $this->validate($request, ['branch_id' => 'required|integer|exists:branches,id']);

        QueryBuilder::update(Database::table('users'), $id, ['branch_id' => $data['branch_id'], 'updated_at' => date('Y-m-d H:i:s')]);
        AuditLogger::log('user.branch_changed', 'user', $id, ['branch_id' => $target['branch_id']], ['branch_id' => $data['branch_id']]);
        Notifier::send($id, 'تغییر شعبه', 'شعبه حساب کاربری شما توسط مسئول تشکل تغییر یافت.', 'branch_changed');

        Response::success(null, 'شعبه کاربر تغییر کرد.');
    }

    public function resetPassword(Request $request)
    {
        $actor = $this->requireUser();
        if (!Auth::can('manage_users')) {
            Response::error('اجازه بازنشانی رمز عبور را ندارید.', 403);
        }
        $id = $request->param('id');
        $target = QueryBuilder::find(Database::table('users'), $id);
        if (!$target) {
            Response::error('کاربر یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($actor, $target['branch_id']);

        $data = $this->validate($request, ['new_password' => 'required|string|min:8']);
        $strengthErrors = PasswordHasher::validateStrength($data['new_password']);
        if (!empty($strengthErrors)) {
            Response::error('رمز عبور جدید ضعیف است.', 422, ['new_password' => $strengthErrors]);
        }

        QueryBuilder::update(Database::table('users'), $id, [
            'password_hash' => PasswordHasher::hash($data['new_password']),
            'force_password_change' => 1,
            'password_changed_at' => date('Y-m-d H:i:s'),
        ]);
        \App\Core\Auth::logoutAllSessions($id);
        AuditLogger::log('user.admin_reset_password', 'user', $id, null, null, $target['branch_id']);
        Notifier::send($id, 'رمز عبور بازنشانی شد', 'رمز عبور حساب شما توسط مدیریت بازنشانی شد. لطفا با رمز جدید وارد شوید.', 'admin_password_reset');

        Response::success(null, 'رمز عبور بازنشانی شد.');
    }

    public function export(Request $request)
    {
        $user = $this->requireUser();
        $qb = $this->baseQuery($user)->withTrashed()->orderBy('id', 'asc');
        $items = $qb->get();

        $rows = array_map(function ($u) {
            return [
                $u['id'], $u['username'], $u['first_name'], $u['last_name'], $u['mobile'],
                $u['national_id'] ?: $u['fida_code'], $u['nationality'] === 'iranian' ? 'ایرانی' : 'غیرایرانی',
                $u['status'], $u['branch_id'], $u['created_at'],
            ];
        }, $items);

        SimpleXlsxWriter::output(
            ['شناسه', 'نام کاربری', 'نام', 'نام خانوادگی', 'موبایل', 'کد ملی/فیدا', 'ملیت', 'وضعیت', 'شعبه', 'تاریخ ثبت'],
            $rows,
            'users.xlsx'
        );
    }

    /** آدرس قابل پخش فایل صوتی تجوید - برای بازبینی توسط مسئول شعبه/مربی هنگام تایید ثبت‌نام */
    private function tajweedAudioUrl($mediaId)
    {
        if (!$mediaId) {
            return null;
        }
        $media = Database::fetchOne(
            "SELECT disk_path FROM `" . Database::table('media_files') . "` WHERE id = :id",
            ['id' => $mediaId]
        );
        return $media ? \App\Core\Uploader::toUrl($media['disk_path']) : null;
    }

    private function presentUser(array $u, $withRoles = false)
    {
        $out = [
            'id' => (int) $u['id'],
            'username' => $u['username'],
            'first_name' => $u['first_name'],
            'last_name' => $u['last_name'],
            'mobile' => $u['mobile'],
            'national_id' => $u['national_id'],
            'fida_code' => $u['fida_code'],
            'nationality' => $u['nationality'],
            'gender' => $u['gender'],
            'branch_id' => $u['branch_id'] !== null ? (int) $u['branch_id'] : null,
            'status' => $u['status'],
            'birth_date' => $u['birth_date'],
            'birth_date_jalali' => $u['birth_date'] ? \App\Core\JalaliDate::toJalaliString($u['birth_date']) : null,
            'created_at' => $u['created_at'],
            'tajweed_audio_url' => $this->tajweedAudioUrl($u['tajweed_audio_media_id'] ?? null),
        ];
        if ($withRoles) {
            $out['roles'] = Auth::rolesFor($u['id']);
            $out['active_role_id'] = $u['active_role_id'] !== null ? (int) $u['active_role_id'] : null;
            $out['address'] = $u['address'];
            $out['father_name'] = $u['father_name'];
            $out['marital_status'] = $u['marital_status'];
            $out['education'] = $u['education'];
            $out['residence_place'] = $u['residence_place'];
            $out['memorization_background'] = $u['memorization_background'];
            $out['social_links'] = $u['social_links'] ? json_decode($u['social_links'], true) : null;
        }
        return $out;
    }
}
