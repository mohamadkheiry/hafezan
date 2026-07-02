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

class LearnerReportController extends Controller
{
    private function table()
    {
        return Database::table('quran_learner_weekly_reports');
    }

    /** آیا کاربر مربی است و اجازه مدیریت گزارش‌های همه (نه فقط قرآن‌آموزان تحت تخصیص) را ندارد */
    private function isRestrictedTeacher(array $user)
    {
        return Auth::hasRole('teacher') && !BranchScope::isOrgManager($user) && !in_array('branch_manager', array_column($user['roles'], 'slug'), true);
    }

    /** آیا قرآن‌آموز مورد نظر در حال حاضر تحت تخصیص این مربی است */
    private function isLearnerAssignedToTeacher($learnerId, $teacherId)
    {
        $qb = QueryBuilder::make(Database::table('teacher_student_assignments'), null);
        $qb->where('learner_id', $learnerId)->where('teacher_id', $teacherId)->whereRaw('`unassigned_at` IS NULL');
        return $qb->count() > 0;
    }

    /**
     * بررسی می‌کند که کاربر جاری اجازه ایجاد/ویرایش/حذف گزارش قرآن‌آموز مشخص‌شده را دارد یا نه.
     * سازنده گزارش، مربی تخصیص‌یافته فعلی، مسئول شعبه یا مسئول تشکل اجازه دارند.
     */
    private function assertCanManage(array $user, array $report)
    {
        BranchScope::assertCanAccessBranch($user, $report['branch_id']);

        if ((int) $report['created_by'] === (int) $user['id']) {
            return;
        }
        if (BranchScope::isOrgManager($user) || in_array('branch_manager', array_column($user['roles'], 'slug'), true)) {
            return;
        }
        if (Auth::hasRole('teacher') && $this->isLearnerAssignedToTeacher($report['learner_id'], $user['id'])) {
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

        if ($search = $request->query('search')) {
            $qb->whereLike('description', $search);
        }
        if ($learnerId = $request->query('learner_id')) {
            $qb->where('learner_id', $learnerId);
        }
        if ($teacherId = $request->query('teacher_id')) {
            $qb->where('teacher_id', $teacherId);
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
        Response::success($this->present($report));
    }

    public function store(Request $request)
    {
        $user = $this->requireUser();
        $data = $this->validate($request, [
            'learner_id' => 'required|integer|exists:users,id',
            'teacher_id' => 'nullable|integer|exists:users,id',
            'branch_id' => 'required|integer|exists:branches,id',
            'report_date' => 'required|string',
            'memorized_pages' => 'nullable|numeric|min:0',
            'last_memorized_page' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'attendance_status' => 'required|in:present,excused_absence,unexcused_absence',
            'score' => 'nullable|numeric|min:0|max:100',
        ], [
            'learner_id' => 'قرآن‌آموز', 'teacher_id' => 'مربی', 'branch_id' => 'شعبه',
            'report_date' => 'تاریخ گزارش', 'memorized_pages' => 'صفحات حفظ‌شده',
            'last_memorized_page' => 'آخرین صفحه حفظ‌شده', 'attendance_status' => 'وضعیت حضور', 'score' => 'امتیاز',
        ]);

        if (!BranchScope::isOrgManager($user) && (int) $data['branch_id'] !== BranchScope::userBranchId($user)) {
            Response::error('فقط می‌توانید برای شعبه خودتان گزارش ثبت کنید.', 403);
        }
        BranchScope::assertCanAccessBranch($user, $data['branch_id']);

        if (Auth::hasRole('teacher') && $this->isRestrictedTeacher($user) && !$this->isLearnerAssignedToTeacher($data['learner_id'], $user['id'])) {
            Response::error('این قرآن‌آموز در حال حاضر به شما تخصیص داده نشده است.', 403);
        }

        $attendance = $data['attendance_status'];
        $memorizedPages = ($attendance === 'present') ? (float) ($data['memorized_pages'] ?? 0) : 0;
        $lastMemorizedPage = ($attendance === 'present') ? ($data['last_memorized_page'] ?? null) : ($data['last_memorized_page'] ?? null);

        $insert = [
            'learner_id' => $data['learner_id'],
            'teacher_id' => $data['teacher_id'] ?? null,
            'branch_id' => $data['branch_id'],
            'report_date' => $this->normalizeReportDate($data['report_date']),
            'memorized_pages' => $memorizedPages,
            'last_memorized_page' => $lastMemorizedPage ?: null,
            'description' => $data['description'] ?? null,
            'attendance_status' => $attendance,
            'score' => (isset($data['score']) && $data['score'] !== '') ? $data['score'] : null,
            'created_by' => $user['id'],
            'created_at' => date('Y-m-d H:i:s'),
        ];

        $id = QueryBuilder::insert($this->table(), $insert);
        AuditLogger::log('learner_report.create', 'quran_learner_weekly_report', $id, null, $insert, $data['branch_id']);

        $branch = QueryBuilder::find(Database::table('branches'), $data['branch_id']);
        Notifier::send($data['learner_id'], 'گزارش هفتگی جدید', 'یک گزارش هفتگی جدید برای شما ثبت شد.', 'learner_report_created', 'quran_learner_weekly_report', $id);
        Notifier::sendToRole('branch_manager', 'گزارش هفتگی جدید', 'یک گزارش هفتگی جدید در شعبه ' . ($branch['name'] ?? '') . ' ثبت شد.', 'learner_report_created', 'quran_learner_weekly_report', $id, $data['branch_id']);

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

        $data = $this->validate($request, [
            'learner_id' => 'nullable|integer|exists:users,id',
            'teacher_id' => 'nullable|integer|exists:users,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'report_date' => 'nullable|string',
            'memorized_pages' => 'nullable|numeric|min:0',
            'last_memorized_page' => 'nullable|string|max:50',
            'description' => 'nullable|string',
            'attendance_status' => 'nullable|in:present,excused_absence,unexcused_absence',
            'score' => 'nullable|numeric|min:0|max:100',
        ], [
            'learner_id' => 'قرآن‌آموز', 'teacher_id' => 'مربی', 'branch_id' => 'شعبه',
            'report_date' => 'تاریخ گزارش', 'memorized_pages' => 'صفحات حفظ‌شده',
            'last_memorized_page' => 'آخرین صفحه حفظ‌شده', 'attendance_status' => 'وضعیت حضور', 'score' => 'امتیاز',
        ]);

        $newBranchId = $data['branch_id'] ?? $report['branch_id'];
        BranchScope::assertCanAccessBranch($user, $newBranchId);

        $attendance = $data['attendance_status'] ?? $report['attendance_status'];

        $update = [];
        if (array_key_exists('learner_id', $data) && $data['learner_id'] !== null) {
            $update['learner_id'] = $data['learner_id'];
        }
        if (array_key_exists('teacher_id', $data)) {
            $update['teacher_id'] = $data['teacher_id'] ?: null;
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
        if (array_key_exists('description', $data)) {
            $update['description'] = $data['description'];
        }
        if (array_key_exists('score', $data)) {
            $update['score'] = ($data['score'] !== '' && $data['score'] !== null) ? $data['score'] : null;
        }

        if (empty($update)) {
            Response::success($this->present($report), 'تغییری اعمال نشد.');
            return;
        }
        $update['updated_at'] = date('Y-m-d H:i:s');
        QueryBuilder::update($this->table(), $id, $update);
        AuditLogger::log('learner_report.update', 'quran_learner_weekly_report', $id, $report, $update, $report['branch_id']);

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
        AuditLogger::log('learner_report.delete', 'quran_learner_weekly_report', $id, $report, null, $report['branch_id']);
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
        AuditLogger::log('learner_report.restore', 'quran_learner_weekly_report', $id, null, null, $report['branch_id']);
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
        $qb->orderBy('report_date', 'desc');
        $items = $qb->get();

        $usersTable = Database::table('users');
        $branchesTable = Database::table('branches');
        $rows = [];
        foreach ($items as $r) {
            $learner = Database::fetchOne("SELECT first_name, last_name FROM `$usersTable` WHERE id = :id", ['id' => $r['learner_id']]);
            $teacher = $r['teacher_id'] ? Database::fetchOne("SELECT first_name, last_name FROM `$usersTable` WHERE id = :id", ['id' => $r['teacher_id']]) : null;
            $branch = Database::fetchOne("SELECT name FROM `$branchesTable` WHERE id = :id", ['id' => $r['branch_id']]);
            $rows[] = [
                $r['id'],
                $learner ? trim($learner['first_name'] . ' ' . $learner['last_name']) : '',
                $teacher ? trim($teacher['first_name'] . ' ' . $teacher['last_name']) : '',
                $branch['name'] ?? '',
                $r['report_date'],
                $this->attendanceLabel($r['attendance_status']),
                $r['memorized_pages'],
                $r['last_memorized_page'],
                $r['score'],
            ];
        }

        SimpleXlsxWriter::output(
            ['شناسه', 'نام قرآن‌آموز', 'نام مربی', 'شعبه', 'تاریخ', 'وضعیت حضور', 'صفحات حفظ‌شده', 'آخرین صفحه', 'امتیاز'],
            $rows,
            'learner-reports.xlsx'
        );
    }

    public function printCard(Request $request)
    {
        $user = $this->requireUser();
        $learnerId = $request->param('learnerId');
        $usersTable = Database::table('users');
        $learner = Database::fetchOne("SELECT * FROM `$usersTable` WHERE id = :id", ['id' => $learnerId]);
        if (!$learner) {
            Response::error('قرآن‌آموز یافت نشد.', 404);
        }
        BranchScope::assertCanAccessBranch($user, $learner['branch_id']);

        $branch = QueryBuilder::find(Database::table('branches'), $learner['branch_id']);

        $assignmentQb = QueryBuilder::make(Database::table('teacher_student_assignments'), null);
        $assignmentQb->where('learner_id', $learnerId)->whereRaw('`unassigned_at` IS NULL');
        $activeAssignment = $assignmentQb->first();
        $teacher = null;
        if ($activeAssignment) {
            $teacher = Database::fetchOne("SELECT * FROM `$usersTable` WHERE id = :id", ['id' => $activeAssignment['teacher_id']]);
        }

        $reportsQb = QueryBuilder::make($this->table());
        $reportsQb->where('learner_id', $learnerId)->orderBy('report_date', 'asc');
        $reports = $reportsQb->get();

        $totalPages = 0;
        $scoreSum = 0;
        $scoreCount = 0;
        $attendanceCounts = ['present' => 0, 'excused_absence' => 0, 'unexcused_absence' => 0];
        foreach ($reports as $r) {
            $totalPages += (float) $r['memorized_pages'];
            if ($r['score'] !== null) {
                $scoreSum += (float) $r['score'];
                $scoreCount++;
            }
            if (isset($attendanceCounts[$r['attendance_status']])) {
                $attendanceCounts[$r['attendance_status']]++;
            }
        }
        $avgScore = $scoreCount > 0 ? round($scoreSum / $scoreCount, 2) : null;

        $rowsHtml = '';
        foreach ($reports as $r) {
            $rowsHtml .= '<tr>'
                . '<td>' . htmlspecialchars(JalaliDate::toJalaliString($r['report_date']) ?: $r['report_date']) . '</td>'
                . '<td>' . htmlspecialchars($this->attendanceLabel($r['attendance_status'])) . '</td>'
                . '<td>' . htmlspecialchars((string) $r['memorized_pages']) . '</td>'
                . '<td>' . htmlspecialchars((string) ($r['last_memorized_page'] ?? '-')) . '</td>'
                . '<td>' . htmlspecialchars($r['score'] !== null ? (string) $r['score'] : '-') . '</td>'
                . '<td>' . htmlspecialchars((string) ($r['description'] ?? '')) . '</td>'
                . '</tr>';
        }
        if ($rowsHtml === '') {
            $rowsHtml = '<tr><td colspan="6">گزارشی ثبت نشده است.</td></tr>';
        }

        $learnerName = htmlspecialchars(trim($learner['first_name'] . ' ' . $learner['last_name']));
        $branchName = htmlspecialchars($branch['name'] ?? '-');
        $teacherName = $teacher ? htmlspecialchars(trim($teacher['first_name'] . ' ' . $teacher['last_name'])) : 'تخصیص داده نشده';

        $html = '<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<title>کارت گزارش قرآن‌آموز - ' . $learnerName . '</title>
<style>
  @page { size: A4; margin: 15mm; }
  body { font-family: Tahoma, Arial, sans-serif; direction: rtl; color: #222; font-size: 13px; }
  h1 { font-size: 18px; text-align: center; margin-bottom: 4px; }
  .subtitle { text-align: center; color: #666; margin-bottom: 20px; }
  .info-box { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; border: 1px solid #ccc; padding: 10px; border-radius: 6px; }
  .info-item { min-width: 200px; }
  .info-item strong { display: inline-block; min-width: 90px; }
  table { width: 100%; border-collapse: collapse; margin-top: 10px; }
  th, td { border: 1px solid #999; padding: 6px 8px; text-align: center; }
  th { background: #f0f0f0; }
  .totals { display: flex; gap: 20px; margin-top: 20px; flex-wrap: wrap; }
  .totals .box { border: 1px solid #999; border-radius: 6px; padding: 10px 16px; text-align: center; flex: 1; }
  .totals .box .num { font-size: 20px; font-weight: bold; display: block; }
  @media print { .no-print { display: none; } }
</style>
</head>
<body>
<h1>کارت گزارش هفتگی قرآن‌آموز</h1>
<div class="subtitle">تشکل قرآنی حافظان صادق</div>

<div class="info-box">
  <div class="info-item"><strong>نام و نام خانوادگی:</strong> ' . $learnerName . '</div>
  <div class="info-item"><strong>شعبه:</strong> ' . $branchName . '</div>
  <div class="info-item"><strong>مربی:</strong> ' . $teacherName . '</div>
</div>

<table>
<thead>
<tr><th>تاریخ</th><th>وضعیت حضور</th><th>صفحات حفظ‌شده</th><th>آخرین صفحه</th><th>امتیاز</th><th>توضیحات</th></tr>
</thead>
<tbody>
' . $rowsHtml . '
</tbody>
</table>

<div class="totals">
  <div class="box"><span class="num">' . htmlspecialchars((string) $totalPages) . '</span>مجموع صفحات حفظ‌شده</div>
  <div class="box"><span class="num">' . htmlspecialchars($avgScore !== null ? (string) $avgScore : '-') . '</span>میانگین امتیاز</div>
  <div class="box"><span class="num">' . $attendanceCounts['present'] . '</span>حضور</div>
  <div class="box"><span class="num">' . $attendanceCounts['excused_absence'] . '</span>غیبت موجه</div>
  <div class="box"><span class="num">' . $attendanceCounts['unexcused_absence'] . '</span>غیبت غیرموجه</div>
</div>

<p class="no-print" style="margin-top:20px;text-align:center;color:#888;">برای ذخیره به صورت PDF از گزینه چاپ مرورگر (Print -&gt; Save as PDF) استفاده کنید.</p>
</body>
</html>';

        Response::html($html);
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
            'learner_id' => (int) $r['learner_id'],
            'teacher_id' => $r['teacher_id'] !== null ? (int) $r['teacher_id'] : null,
            'branch_id' => (int) $r['branch_id'],
            'report_date' => $r['report_date'],
            'report_date_jalali' => JalaliDate::toJalaliString($r['report_date']),
            'memorized_pages' => (float) $r['memorized_pages'],
            'last_memorized_page' => $r['last_memorized_page'],
            'description' => $r['description'],
            'attendance_status' => $r['attendance_status'],
            'attendance_status_label' => $this->attendanceLabel($r['attendance_status']),
            'score' => $r['score'] !== null ? (float) $r['score'] : null,
            'created_by' => (int) $r['created_by'],
            'created_at' => $r['created_at'],
            'updated_at' => $r['updated_at'],
        ];
    }
}
