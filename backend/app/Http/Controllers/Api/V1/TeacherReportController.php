<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\AuditLogger;
use App\Core\Auth;
use App\Core\BranchScope;
use App\Core\Controller;
use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\Notifier;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;
use App\Core\SimpleXlsxWriter;

class TeacherReportController extends Controller
{
    private function table()
    {
        return Database::table('teacher_weekly_reports');
    }

    private function isManager(array $user)
    {
        return BranchScope::isOrgManager($user) || in_array('branch_manager', array_column($user['roles'], 'slug'), true);
    }

    private function assertCanManage(array $user, array $report)
    {
        BranchScope::assertCanAccessBranch($user, $report['branch_id']);
        if ((int) $report['teacher_id'] === (int) $user['id']) {
            return;
        }
        if ($this->isManager($user)) {
            return;
        }
        Response::error('شما اجازه دسترسی به این گزارش را ندارید.', 403, [], 'forbidden');
    }

    private function normalizeReportDate($value)
    {
        if (empty($value)) {
            return null;
        }
        $value = trim($value);
        return (strpos($value, '/') !== false) ? JalaliDate::toGregorianString($value) : $value;
    }

    public function index(Request $request)
    {
        $user = $this->requireUser();
        $qb = QueryBuilder::make($this->table());

        if (!BranchScope::isOrgManager($user)) {
            $qb->where('branch_id', BranchScope::userBranchId($user));
        } elseif ($branchId = $request->query('branch_id')) {
            $qb->where('branch_id', $branchId);
        }

        if (!$this->isManager($user)) {
            $qb->where('teacher_id', $user['id']);
        } elseif ($teacherId = $request->query('teacher_id')) {
            $qb->where('teacher_id', $teacherId);
        }

        if ($search = $request->query('search')) {
            $qb->whereLike('description', $search);
        }
        if ($dateFrom = $request->query('date_from')) {
            $qb->where('report_date', '>=', $this->normalizeReportDate($dateFrom));
        }
        if ($dateTo = $request->query('date_to')) {
            $qb->where('report_date', '<=', $this->normalizeReportDate($dateTo));
        }
        if ($attendance = $request->query('attendance')) {
            $qb->where('attendance_status', $attendance);
        }
        if ($request->query('score_min') !== null && $request->query('score_min') !== '') {
            $qb->where('score', '>=', $request->query('score_min'));
        }
        if ($request->query('score_max') !== null && $request->query('score_max') !== '') {
            $qb->where('score', '<=', $request->query('score_max'));
        }
        if ($request->query('study_status') !== null && $request->query('study_status') !== '') {
            $qb->where('study_70min_status', (int) $request->query('study_status'));
        }

        $sort = $request->query('sort', 'newest');
        if ($sort === 'oldest') {
            $qb->orderBy('report_date', 'asc');
        } elseif ($sort === 'score') {
            $qb->orderBy('score', 'desc');
        } else {
            $qb->orderBy('report_date', 'desc');
        }

        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = array_map([$this, 'present'], $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function show(Request $request)
    {
        $user = $this->requireUser();
        $report = QueryBuilder::find($this->table(), $request->param('id'));
        if (!$report) {
            Response::error('گزارش یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($user, $report['branch_id']);
        if ((int) $report['teacher_id'] !== (int) $user['id'] && !$this->isManager($user)) {
            Response::error('شما اجازه دسترسی به این گزارش را ندارید.', 403);
        }
        Response::success($this->present($report));
    }

    private function validationRules($forUpdate = false)
    {
        $req = $forUpdate ? 'nullable' : 'required';
        return [
            'teacher_id' => $forUpdate ? 'nullable|integer|exists:users,id' : 'nullable|integer|exists:users,id',
            'branch_id' => "$req|integer|exists:branches,id",
            'report_date' => "$req|string",
            'attendance_status' => "$req|in:present,excused_absence,unexcused_absence",
            'memorized_pages' => 'nullable|numeric|min:0',
            'last_memorized_page' => 'nullable|string|max:50',
            'score' => 'nullable|numeric|min:0|max:100',
            'description' => 'nullable|string',
            'tafsir_audio_count' => 'nullable|integer|min:0',
            'nahj_audio_count' => 'nullable|integer|min:0',
            'meraj_audio_count' => 'nullable|integer|min:0',
            'study_70min_status' => 'nullable|in:0,1',
            'studied_book_name' => 'nullable|string|max:255',
        ];
    }

    private function labels()
    {
        return [
            'teacher_id' => 'مربی', 'branch_id' => 'شعبه', 'report_date' => 'تاریخ گزارش',
            'attendance_status' => 'وضعیت حضور', 'memorized_pages' => 'صفحات حفظ‌شده',
            'last_memorized_page' => 'آخرین صفحه حفظ‌شده', 'score' => 'امتیاز', 'tafsir_audio_count' => 'تعداد صوت تفسیر',
            'nahj_audio_count' => 'تعداد صوت نهج‌البلاغه', 'meraj_audio_count' => 'تعداد صوت معراج',
            'study_70min_status' => 'وضعیت مطالعه ۷۰ دقیقه‌ای', 'studied_book_name' => 'نام کتاب مطالعه‌شده',
        ];
    }

    /** studied_book_name فقط زمانی الزامی است که study_70min_status = 1 */
    private function assertStudiedBookName(array $data, $fallbackStatus = null, $fallbackBook = null)
    {
        $status = array_key_exists('study_70min_status', $data) ? (int) $data['study_70min_status'] : (int) $fallbackStatus;
        $book = array_key_exists('studied_book_name', $data) ? $data['studied_book_name'] : $fallbackBook;
        if ($status === 1 && empty($book)) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, ['studied_book_name' => ['نام کتاب مطالعه‌شده هنگام تکمیل مطالعه ۷۰ دقیقه‌ای الزامی است.']]);
        }
    }

    public function store(Request $request)
    {
        $user = $this->requireUser();
        $data = $this->validate($request, $this->validationRules(false), $this->labels());
        $this->assertStudiedBookName($data);

        $teacherId = $data['teacher_id'] ?? $user['id'];
        if ((int) $teacherId !== (int) $user['id'] && !$this->isManager($user)) {
            Response::error('شما فقط می‌توانید گزارش خود را ثبت کنید.', 403);
        }

        if (!BranchScope::isOrgManager($user) && (int) $data['branch_id'] !== BranchScope::userBranchId($user)) {
            Response::error('فقط می‌توانید برای شعبه خودتان گزارش ثبت کنید.', 403);
        }
        BranchScope::assertCanAccessBranch($user, $data['branch_id']);

        $attendance = $data['attendance_status'];
        $memorizedPages = ($attendance === 'present') ? (float) ($data['memorized_pages'] ?? 0) : 0;

        $insert = [
            'teacher_id' => $teacherId,
            'branch_id' => $data['branch_id'],
            'report_date' => $this->normalizeReportDate($data['report_date']),
            'attendance_status' => $attendance,
            'memorized_pages' => $memorizedPages,
            'last_memorized_page' => $data['last_memorized_page'] ?? null,
            'score' => (isset($data['score']) && $data['score'] !== '') ? $data['score'] : null,
            'description' => $data['description'] ?? null,
            'tafsir_audio_count' => (int) ($data['tafsir_audio_count'] ?? 0),
            'nahj_audio_count' => (int) ($data['nahj_audio_count'] ?? 0),
            'meraj_audio_count' => (int) ($data['meraj_audio_count'] ?? 0),
            'study_70min_status' => (int) ($data['study_70min_status'] ?? 0),
            'studied_book_name' => ((int) ($data['study_70min_status'] ?? 0) === 1) ? ($data['studied_book_name'] ?? null) : null,
            'created_by' => $user['id'],
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $id = QueryBuilder::insert($this->table(), $insert);
        AuditLogger::log('teacher_report.create', 'teacher_weekly_report', $id, null, $insert, $data['branch_id']);

        $branch = QueryBuilder::find(Database::table('branches'), $data['branch_id']);
        Notifier::sendToRole('branch_manager', 'گزارش هفتگی مربی', 'یک گزارش هفتگی مربی جدید در شعبه ' . ($branch['name'] ?? '') . ' ثبت شد.', 'teacher_report_created', 'teacher_weekly_report', $id, $data['branch_id']);

        Response::success($this->present(QueryBuilder::find($this->table(), $id)), 'گزارش با موفقیت ثبت شد.', 201);
    }

    public function update(Request $request)
    {
        $user = $this->requireUser();
        $id = $request->param('id');
        $report = QueryBuilder::find($this->table(), $id);
        if (!$report) {
            Response::error('گزارش یافت نشد.', 404);
        }
        $this->assertCanManage($user, $report);

        $data = $this->validate($request, $this->validationRules(true), $this->labels());
        $this->assertStudiedBookName($data, $report['study_70min_status'], $report['studied_book_name']);

        $newBranchId = $data['branch_id'] ?? $report['branch_id'];
        BranchScope::assertCanAccessBranch($user, $newBranchId);

        $attendance = $data['attendance_status'] ?? $report['attendance_status'];

        $update = [];
        if (array_key_exists('teacher_id', $data) && $data['teacher_id'] && $this->isManager($user)) {
            $update['teacher_id'] = $data['teacher_id'];
        }
        if (array_key_exists('branch_id', $data) && $data['branch_id'] !== null) {
            $update['branch_id'] = $data['branch_id'];
        }
        if (!empty($data['report_date'])) {
            $update['report_date'] = $this->normalizeReportDate($data['report_date']);
        }
        if (array_key_exists('attendance_status', $data) && $data['attendance_status'] !== null) {
            $update['attendance_status'] = $data['attendance_status'];
        }
        if (array_key_exists('memorized_pages', $data) || array_key_exists('attendance_status', $data)) {
            $update['memorized_pages'] = ($attendance === 'present') ? (float) ($data['memorized_pages'] ?? $report['memorized_pages']) : 0;
        }
        if (array_key_exists('last_memorized_page', $data)) {
            $update['last_memorized_page'] = $data['last_memorized_page'] ?: null;
        }
        if (array_key_exists('score', $data)) {
            $update['score'] = ($data['score'] !== '' && $data['score'] !== null) ? $data['score'] : null;
        }
        if (array_key_exists('description', $data)) {
            $update['description'] = $data['description'];
        }
        foreach (['tafsir_audio_count', 'nahj_audio_count', 'meraj_audio_count'] as $col) {
            if (array_key_exists($col, $data) && $data[$col] !== null && $data[$col] !== '') {
                $update[$col] = (int) $data[$col];
            }
        }
        if (array_key_exists('study_70min_status', $data) && $data['study_70min_status'] !== null && $data['study_70min_status'] !== '') {
            $update['study_70min_status'] = (int) $data['study_70min_status'];
        }
        $effectiveStudyStatus = array_key_exists('study_70min_status', $update) ? $update['study_70min_status'] : (int) $report['study_70min_status'];
        if (array_key_exists('studied_book_name', $data) || array_key_exists('study_70min_status', $update)) {
            $update['studied_book_name'] = ($effectiveStudyStatus === 1) ? ($data['studied_book_name'] ?? $report['studied_book_name']) : null;
        }

        if (empty($update)) {
            Response::success($this->present($report), 'تغییری اعمال نشد.');
            return;
        }
        $update['updated_at'] = date('Y-m-d H:i:s');
        QueryBuilder::update($this->table(), $id, $update);
        AuditLogger::log('teacher_report.update', 'teacher_weekly_report', $id, $report, $update, $report['branch_id']);

        Response::success($this->present(QueryBuilder::find($this->table(), $id)), 'گزارش به‌روزرسانی شد.');
    }

    public function destroy(Request $request)
    {
        $user = $this->requireUser();
        $id = $request->param('id');
        $report = QueryBuilder::find($this->table(), $id);
        if (!$report) {
            Response::error('گزارش یافت نشد.', 404);
        }
        $this->assertCanManage($user, $report);

        QueryBuilder::softDelete($this->table(), $id);
        AuditLogger::log('teacher_report.delete', 'teacher_weekly_report', $id, $report, null, $report['branch_id']);
        Response::success(null, 'گزارش حذف شد.');
    }

    public function restore(Request $request)
    {
        $user = $this->requireUser();
        $id = $request->param('id');
        $qb = QueryBuilder::make($this->table())->withTrashed()->where('id', $id);
        $report = $qb->first();
        if (!$report) {
            Response::error('گزارش یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($user, $report['branch_id']);

        QueryBuilder::restore($this->table(), $id);
        AuditLogger::log('teacher_report.restore', 'teacher_weekly_report', $id, null, null, $report['branch_id']);
        Response::success(null, 'گزارش بازیابی شد.');
    }

    public function export(Request $request)
    {
        $user = $this->requireUser();
        $qb = QueryBuilder::make($this->table());
        if (!BranchScope::isOrgManager($user)) {
            $qb->where('branch_id', BranchScope::userBranchId($user));
        } elseif ($branchId = $request->query('branch_id')) {
            $qb->where('branch_id', $branchId);
        }
        if (!$this->isManager($user)) {
            $qb->where('teacher_id', $user['id']);
        }
        $qb->orderBy('report_date', 'desc');
        $items = $qb->get();

        $usersTable = Database::table('users');
        $branchesTable = Database::table('branches');
        $rows = [];
        foreach ($items as $r) {
            $teacher = Database::fetchOne("SELECT first_name, last_name FROM `$usersTable` WHERE id = :id", ['id' => $r['teacher_id']]);
            $branch = Database::fetchOne("SELECT name FROM `$branchesTable` WHERE id = :id", ['id' => $r['branch_id']]);
            $rows[] = [
                $r['id'],
                $teacher ? trim($teacher['first_name'] . ' ' . $teacher['last_name']) : '',
                $branch['name'] ?? '',
                $r['report_date'],
                $this->attendanceLabel($r['attendance_status']),
                $r['memorized_pages'],
                $r['last_memorized_page'],
                $r['score'],
                $r['tafsir_audio_count'],
                $r['nahj_audio_count'],
                $r['meraj_audio_count'],
                $r['study_70min_status'] ? 'دارد' : 'ندارد',
                $r['studied_book_name'],
            ];
        }

        SimpleXlsxWriter::output(
            ['شناسه', 'نام مربی', 'شعبه', 'تاریخ', 'وضعیت حضور', 'صفحات حفظ‌شده', 'آخرین صفحه', 'امتیاز',
                'تعداد صوت تفسیر', 'تعداد صوت نهج‌البلاغه', 'تعداد صوت معراج', 'مطالعه ۷۰ دقیقه‌ای', 'نام کتاب مطالعه‌شده'],
            $rows,
            'teacher-reports.xlsx'
        );
    }

    private function attendanceLabel($status)
    {
        $map = [
            'present' => 'حاضر',
            'excused_absence' => 'غیبت موجه',
            'unexcused_absence' => 'غیبت غیرموجه',
        ];
        return $map[$status] ?? $status;
    }

    private function present(array $r)
    {
        return [
            'id' => (int) $r['id'],
            'teacher_id' => (int) $r['teacher_id'],
            'branch_id' => (int) $r['branch_id'],
            'report_date' => $r['report_date'],
            'report_date_jalali' => JalaliDate::toJalaliString($r['report_date']),
            'attendance_status' => $r['attendance_status'],
            'attendance_status_label' => $this->attendanceLabel($r['attendance_status']),
            'memorized_pages' => (float) $r['memorized_pages'],
            'last_memorized_page' => $r['last_memorized_page'],
            'score' => $r['score'] !== null ? (float) $r['score'] : null,
            'description' => $r['description'],
            'tafsir_audio_count' => (int) $r['tafsir_audio_count'],
            'nahj_audio_count' => (int) $r['nahj_audio_count'],
            'meraj_audio_count' => (int) $r['meraj_audio_count'],
            'study_70min_status' => (int) $r['study_70min_status'],
            'studied_book_name' => $r['studied_book_name'],
            'created_by' => (int) $r['created_by'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ];
    }
}
