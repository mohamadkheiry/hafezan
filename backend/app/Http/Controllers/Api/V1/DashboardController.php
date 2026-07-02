<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Auth;
use App\Core\BranchScope;
use App\Core\Controller;
use App\Core\Database;
use App\Core\JalaliDate;
use App\Core\Request;
use App\Core\Response;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->requireUser();
        $roleSlug = Auth::activeRoleSlug();

        switch ($roleSlug) {
            case 'quran_learner':
                $data = $this->learnerDashboard($user);
                break;
            case 'teacher':
                $data = $this->teacherDashboard($user);
                break;
            case 'branch_manager':
                $data = $this->branchManagerDashboard($user);
                break;
            case 'organization_manager':
                $data = $this->organizationManagerDashboard($user);
                break;
            default:
                $data = ['role' => $roleSlug];
        }

        $data['role'] = $roleSlug;
        Response::success($data);
    }

    private function learnerDashboard(array $user)
    {
        $usersTable = Database::table('users');
        $assignmentsTable = Database::table('teacher_student_assignments');
        $reportsTable = Database::table('quran_learner_weekly_reports');

        $learnerId = (int) $user['id'];

        $assignment = Database::fetchOne(
            "SELECT ta.*, u.first_name AS teacher_first_name, u.last_name AS teacher_last_name
             FROM `$assignmentsTable` ta
             LEFT JOIN `$usersTable` u ON u.id = ta.teacher_id
             WHERE ta.learner_id = :lid AND ta.unassigned_at IS NULL
             ORDER BY ta.assigned_at DESC LIMIT 1",
            ['lid' => $learnerId]
        );

        $teacher = null;
        if ($assignment) {
            $teacher = [
                'id' => (int) $assignment['teacher_id'],
                'name' => trim($assignment['teacher_first_name'] . ' ' . $assignment['teacher_last_name']),
                'assigned_at' => $assignment['assigned_at'],
            ];
        }

        $recentReports = Database::fetchAll(
            "SELECT * FROM `$reportsTable` WHERE learner_id = :lid AND deleted_at IS NULL
             ORDER BY report_date DESC, id DESC LIMIT 10",
            ['lid' => $learnerId]
        );
        $recentReports = array_map(function ($r) {
            $r['report_date_jalali'] = JalaliDate::toJalaliString($r['report_date']);
            return $r;
        }, $recentReports);

        $avgRow = Database::fetchOne(
            "SELECT AVG(score) AS avg_score FROM `$reportsTable` WHERE learner_id = :lid AND deleted_at IS NULL AND score IS NOT NULL",
            ['lid' => $learnerId]
        );
        $averageScore = $avgRow && $avgRow['avg_score'] !== null ? round((float) $avgRow['avg_score'], 2) : null;

        $attendanceRows = Database::fetchAll(
            "SELECT attendance_status, COUNT(*) AS c FROM `$reportsTable`
             WHERE learner_id = :lid AND deleted_at IS NULL GROUP BY attendance_status",
            ['lid' => $learnerId]
        );
        $attendanceSummary = ['present' => 0, 'excused_absence' => 0, 'unexcused_absence' => 0];
        foreach ($attendanceRows as $row) {
            $attendanceSummary[$row['attendance_status']] = (int) $row['c'];
        }

        $totalRow = Database::fetchOne(
            "SELECT SUM(memorized_pages) AS total_pages FROM `$reportsTable` WHERE learner_id = :lid AND deleted_at IS NULL",
            ['lid' => $learnerId]
        );
        $totalMemorizedPages = $totalRow ? (float) $totalRow['total_pages'] : 0;

        $latestRow = Database::fetchOne(
            "SELECT last_memorized_page FROM `$reportsTable`
             WHERE learner_id = :lid AND deleted_at IS NULL
             ORDER BY report_date DESC, id DESC LIMIT 1",
            ['lid' => $learnerId]
        );
        $latestLastMemorizedPage = $latestRow ? $latestRow['last_memorized_page'] : null;

        return [
            'profile' => [
                'id' => $learnerId,
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'branch_id' => $user['branch_id'] !== null ? (int) $user['branch_id'] : null,
                'status' => $user['status'],
            ],
            'teacher' => $teacher,
            'recent_reports' => $recentReports,
            'average_score' => $averageScore,
            'attendance_summary' => $attendanceSummary,
            'total_memorized_pages' => $totalMemorizedPages,
            'latest_last_memorized_page' => $latestLastMemorizedPage,
        ];
    }

    private function teacherDashboard(array $user)
    {
        $assignmentsTable = Database::table('teacher_student_assignments');
        $reportsTable = Database::table('teacher_weekly_reports');

        $teacherId = (int) $user['id'];

        $assignedLearnersCountRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$assignmentsTable` WHERE teacher_id = :tid AND unassigned_at IS NULL",
            ['tid' => $teacherId]
        );
        $assignedLearnersCount = (int) ($assignedLearnersCountRow['c'] ?? 0);

        $recentReports = Database::fetchAll(
            "SELECT * FROM `$reportsTable` WHERE teacher_id = :tid AND deleted_at IS NULL
             ORDER BY report_date DESC, id DESC LIMIT 10",
            ['tid' => $teacherId]
        );
        $recentReports = array_map(function ($r) {
            $r['report_date_jalali'] = JalaliDate::toJalaliString($r['report_date']);
            return $r;
        }, $recentReports);

        $avgRow = Database::fetchOne(
            "SELECT AVG(score) AS avg_score FROM `$reportsTable` WHERE teacher_id = :tid AND deleted_at IS NULL AND score IS NOT NULL",
            ['tid' => $teacherId]
        );
        $averageScore = $avgRow && $avgRow['avg_score'] !== null ? round((float) $avgRow['avg_score'], 2) : null;

        $thisMonthRow = Database::fetchOne(
            "SELECT SUM(memorized_pages) AS total_pages FROM `$reportsTable`
             WHERE teacher_id = :tid AND deleted_at IS NULL
             AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
            ['tid' => $teacherId]
        );
        $memorizedPagesThisMonth = $thisMonthRow ? (float) $thisMonthRow['total_pages'] : 0;

        $lastMonthRow = Database::fetchOne(
            "SELECT SUM(memorized_pages) AS total_pages FROM `$reportsTable`
             WHERE teacher_id = :tid AND deleted_at IS NULL
             AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m')",
            ['tid' => $teacherId]
        );
        $memorizedPagesLastMonth = $lastMonthRow ? (float) $lastMonthRow['total_pages'] : 0;

        $selfDevRow = Database::fetchOne(
            "SELECT SUM(tafsir_audio_count) AS tafsir_total, SUM(nahj_audio_count) AS nahj_total, SUM(meraj_audio_count) AS meraj_total
             FROM `$reportsTable` WHERE teacher_id = :tid AND deleted_at IS NULL",
            ['tid' => $teacherId]
        );

        return [
            'profile' => [
                'id' => $teacherId,
                'first_name' => $user['first_name'],
                'last_name' => $user['last_name'],
                'branch_id' => $user['branch_id'] !== null ? (int) $user['branch_id'] : null,
                'status' => $user['status'],
            ],
            'assigned_learners_count' => $assignedLearnersCount,
            'recent_reports' => $recentReports,
            'average_score' => $averageScore,
            'memorized_pages_this_month' => $memorizedPagesThisMonth,
            'memorized_pages_last_month' => $memorizedPagesLastMonth,
            'self_development_totals' => [
                'tafsir_audio_count' => (int) ($selfDevRow['tafsir_total'] ?? 0),
                'nahj_audio_count' => (int) ($selfDevRow['nahj_total'] ?? 0),
                'meraj_audio_count' => (int) ($selfDevRow['meraj_total'] ?? 0),
            ],
        ];
    }

    private function branchManagerDashboard(array $user)
    {
        $usersTable = Database::table('users');
        $rolesTable = Database::table('roles');
        $userRolesTable = Database::table('user_roles');
        $learnerReportsTable = Database::table('quran_learner_weekly_reports');
        $teacherReportsTable = Database::table('teacher_weekly_reports');

        $branchId = BranchScope::userBranchId($user);

        $statusRows = Database::fetchAll(
            "SELECT status, COUNT(*) AS c FROM `$usersTable`
             WHERE branch_id = :bid AND deleted_at IS NULL GROUP BY status",
            ['bid' => $branchId]
        );
        $usersByStatus = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'inactive' => 0];
        foreach ($statusRows as $row) {
            $usersByStatus[$row['status']] = (int) $row['c'];
        }

        $roleRows = Database::fetchAll(
            "SELECT r.slug, COUNT(*) AS c FROM `$userRolesTable` ur
             INNER JOIN `$usersTable` u ON u.id = ur.user_id
             INNER JOIN `$rolesTable` r ON r.id = ur.role_id
             WHERE u.branch_id = :bid AND u.deleted_at IS NULL
             GROUP BY r.slug",
            ['bid' => $branchId]
        );
        $usersByRole = [];
        foreach ($roleRows as $row) {
            $usersByRole[$row['slug']] = (int) $row['c'];
        }

        $pendingCount = $usersByStatus['pending'];

        $learnerReportsThisMonthRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$learnerReportsTable`
             WHERE branch_id = :bid AND deleted_at IS NULL
             AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
            ['bid' => $branchId]
        );
        $teacherReportsThisMonthRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$teacherReportsTable`
             WHERE branch_id = :bid AND deleted_at IS NULL
             AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
            ['bid' => $branchId]
        );
        $reportsThisMonth = (int) ($learnerReportsThisMonthRow['c'] ?? 0) + (int) ($teacherReportsThisMonthRow['c'] ?? 0);

        $newApprovedThisMonthRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$usersTable`
             WHERE branch_id = :bid AND deleted_at IS NULL AND status = 'approved'
             AND DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
            ['bid' => $branchId]
        );
        $newApprovedLastMonthRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$usersTable`
             WHERE branch_id = :bid AND deleted_at IS NULL AND status = 'approved'
             AND DATE_FORMAT(created_at, '%Y-%m') = DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 MONTH), '%Y-%m')",
            ['bid' => $branchId]
        );

        return [
            'branch_id' => $branchId,
            'users_by_status' => $usersByStatus,
            'users_by_role' => $usersByRole,
            'pending_approvals_count' => $pendingCount,
            'reports_this_month' => $reportsThisMonth,
            'growth' => [
                'new_approved_this_month' => (int) ($newApprovedThisMonthRow['c'] ?? 0),
                'new_approved_last_month' => (int) ($newApprovedLastMonthRow['c'] ?? 0),
            ],
        ];
    }

    private function organizationManagerDashboard(array $user)
    {
        $usersTable = Database::table('users');
        $branchesTable = Database::table('branches');
        $learnerReportsTable = Database::table('quran_learner_weekly_reports');
        $teacherReportsTable = Database::table('teacher_weekly_reports');
        $galleryTable = Database::table('gallery_items');
        $blogArticlesTable = Database::table('blog_articles');

        $statusRows = Database::fetchAll(
            "SELECT status, COUNT(*) AS c FROM `$usersTable` WHERE deleted_at IS NULL GROUP BY status"
        );
        $usersByStatus = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'inactive' => 0];
        foreach ($statusRows as $row) {
            $usersByStatus[$row['status']] = (int) $row['c'];
        }

        $branches = Database::fetchAll("SELECT id, name FROM `$branchesTable` WHERE deleted_at IS NULL ORDER BY name ASC");
        $branchComparison = [];
        foreach ($branches as $branch) {
            $bid = (int) $branch['id'];
            $userCountRow = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM `$usersTable` WHERE branch_id = :bid AND deleted_at IS NULL",
                ['bid' => $bid]
            );
            $learnerReportsRow = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM `$learnerReportsTable`
                 WHERE branch_id = :bid AND deleted_at IS NULL
                 AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
                ['bid' => $bid]
            );
            $teacherReportsRow = Database::fetchOne(
                "SELECT COUNT(*) AS c FROM `$teacherReportsTable`
                 WHERE branch_id = :bid AND deleted_at IS NULL
                 AND DATE_FORMAT(report_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')",
                ['bid' => $bid]
            );
            $branchComparison[] = [
                'branch_id' => $bid,
                'branch_name' => $branch['name'],
                'user_count' => (int) ($userCountRow['c'] ?? 0),
                'reports_this_month' => (int) ($learnerReportsRow['c'] ?? 0) + (int) ($teacherReportsRow['c'] ?? 0),
            ];
        }

        $totalLearnerReportsRow = Database::fetchOne("SELECT COUNT(*) AS c FROM `$learnerReportsTable` WHERE deleted_at IS NULL");
        $totalTeacherReportsRow = Database::fetchOne("SELECT COUNT(*) AS c FROM `$teacherReportsTable` WHERE deleted_at IS NULL");
        $totalReports = (int) ($totalLearnerReportsRow['c'] ?? 0) + (int) ($totalTeacherReportsRow['c'] ?? 0);

        $pendingCount = $usersByStatus['pending'];

        $galleryCountRow = Database::fetchOne("SELECT COUNT(*) AS c FROM `$galleryTable` WHERE deleted_at IS NULL");
        $publishedBlogCountRow = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `$blogArticlesTable` WHERE deleted_at IS NULL AND status = 'published'"
        );

        $growthRows = Database::fetchAll(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c FROM `$usersTable`
             WHERE deleted_at IS NULL AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
             GROUP BY ym ORDER BY ym ASC"
        );
        $growthTrend = array_map(function ($row) {
            return ['month' => $row['ym'], 'new_users' => (int) $row['c']];
        }, $growthRows);

        return [
            'users_by_status' => $usersByStatus,
            'branch_comparison' => $branchComparison,
            'total_reports' => $totalReports,
            'pending_approvals_count' => $pendingCount,
            'media_stats' => [
                'gallery_items_count' => (int) ($galleryCountRow['c'] ?? 0),
                'published_blog_articles_count' => (int) ($publishedBlogCountRow['c'] ?? 0),
            ],
            'growth_trend' => $growthTrend,
        ];
    }
}
