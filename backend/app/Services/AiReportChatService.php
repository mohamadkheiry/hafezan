<?php

namespace App\Services;

use App\Core\Database;

/**
 * چت‌بات گزارش‌گیری هوشمند برای مسئول تشکل.
 * برای امنیت، هوش مصنوعی هرگز مستقیم SQL نمی‌نویسد؛ فقط از میان یک فهرست ثابت و امن
 * از انواع گزارش (whitelist) با فیلترهای محدود انتخاب می‌کند. اجرای واقعی کوئری همیشه
 * توسط کدهای از پیش نوشته‌شده و parameterized این کلاس انجام می‌شود.
 */
class AiReportChatService
{
    const REPORT_TYPES = [
        'users_summary' => ['branch_id'],
        'reports_trend' => ['type', 'branch_id', 'date_from', 'date_to'],
        'branch_comparison' => [],
        'attendance_summary' => ['type', 'branch_id', 'date_from', 'date_to'],
        'score_distribution' => ['type', 'branch_id', 'date_from', 'date_to'],
        'growth_trend' => ['months'],
        'blog_ai_stats' => [],
    ];

    public static function ask($question, array $history, $userId)
    {
        $settings = OpenAiClient::loadSettings();
        $client = new OpenAiClient($settings);

        $messages = [['role' => 'system', 'content' => self::systemPrompt()]];
        foreach (array_slice($history, -6) as $h) {
            if (in_array($h['role'] ?? '', ['user', 'assistant'], true) && !empty($h['content'])) {
                $messages[] = ['role' => $h['role'], 'content' => (string) $h['content']];
            }
        }
        $messages[] = ['role' => 'user', 'content' => (string) $question];

        $ai = $client->chatComplete($messages, ['model' => $settings['chat_model'] ?? 'gpt-4o-mini']);

        $reportType = $ai['report_type'] ?? null;
        if (!isset(self::REPORT_TYPES[$reportType])) {
            return [
                'reply_text' => $ai['reply_text'] ?? 'متوجه نوع گزارش درخواستی نشدم. لطفا سوال خود را واضح‌تر یا با اشاره به آمار مورد نظر (کاربران، گزارش‌ها، شعبه‌ها، حضور و غیاب، نمرات، رشد، بلاگ) بپرسید.',
                'report_type' => null,
            ];
        }

        $filters = self::sanitizeFilters($reportType, is_array($ai['filters'] ?? null) ? $ai['filters'] : []);
        $result = self::runReport($reportType, $filters);

        return array_merge($result, [
            'reply_text' => $ai['reply_text'] ?? ('گزارش «' . ($ai['title'] ?? $reportType) . '» آماده شد.'),
            'title' => $ai['title'] ?? self::defaultTitle($reportType),
            'chart_type' => in_array($ai['chart_type'] ?? '', ['bar', 'line', 'pie', 'table'], true) ? $ai['chart_type'] : ($result['chart']['type'] ?? 'table'),
            'report_type' => $reportType,
            'filters_used' => $filters,
        ]);
    }

    public static function exportReport($reportType, array $filters)
    {
        if (!isset(self::REPORT_TYPES[$reportType])) {
            throw new \InvalidArgumentException('نوع گزارش نامعتبر است.');
        }
        return self::runReport($reportType, self::sanitizeFilters($reportType, $filters));
    }

    private static function sanitizeFilters($reportType, array $raw)
    {
        $allowed = self::REPORT_TYPES[$reportType];
        $out = [];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $raw) || $raw[$key] === null || $raw[$key] === '') {
                continue;
            }
            switch ($key) {
                case 'branch_id':
                    $bid = (int) $raw[$key];
                    $exists = Database::fetchOne('SELECT id FROM `' . Database::table('branches') . '` WHERE id = :id', ['id' => $bid]);
                    if ($exists) {
                        $out['branch_id'] = $bid;
                    }
                    break;
                case 'type':
                    $out['type'] = in_array($raw[$key], ['learner', 'teacher'], true) ? $raw[$key] : 'learner';
                    break;
                case 'date_from':
                case 'date_to':
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw[$key])) {
                        $out[$key] = $raw[$key];
                    }
                    break;
                case 'months':
                    $out['months'] = max(1, min(24, (int) $raw[$key]));
                    break;
            }
        }
        return $out;
    }

    private static function dateRangeClause(array $filters, $column = 'report_date')
    {
        $clause = '';
        $params = [];
        if (!empty($filters['date_from'])) {
            $clause .= " AND `$column` >= :date_from";
            $params['date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $clause .= " AND `$column` <= :date_to";
            $params['date_to'] = $filters['date_to'];
        }
        return [$clause, $params];
    }

    private static function runReport($reportType, array $filters)
    {
        switch ($reportType) {
            case 'users_summary':
                return self::usersSummary($filters);
            case 'reports_trend':
                return self::reportsTrend($filters);
            case 'branch_comparison':
                return self::branchComparison();
            case 'attendance_summary':
                return self::attendanceSummary($filters);
            case 'score_distribution':
                return self::scoreDistribution($filters);
            case 'growth_trend':
                return self::growthTrend($filters);
            case 'blog_ai_stats':
                return self::blogAiStats();
        }
    }

    private static function usersSummary(array $filters)
    {
        $sql = "SELECT b.name AS branch_name, u.status, COUNT(*) AS c
                FROM `" . Database::table('users') . "` u
                LEFT JOIN `" . Database::table('branches') . "` b ON b.id = u.branch_id
                WHERE u.deleted_at IS NULL";
        $params = [];
        if (!empty($filters['branch_id'])) {
            $sql .= ' AND u.branch_id = :branch_id';
            $params['branch_id'] = $filters['branch_id'];
        }
        $sql .= ' GROUP BY b.name, u.status ORDER BY b.name';
        $rows = Database::fetchAll($sql, $params);

        $byBranch = [];
        foreach ($rows as $r) {
            $branch = $r['branch_name'] ?? 'بدون شعبه';
            $byBranch[$branch][$r['status']] = (int) $r['c'];
        }
        $statuses = ['pending' => 'در انتظار', 'approved' => 'تاییدشده', 'rejected' => 'ردشده', 'inactive' => 'غیرفعال'];
        $tableRows = [];
        $labels = [];
        $series = [];
        foreach ($statuses as $k => $label) {
            $series[$k] = ['name' => $label, 'data' => []];
        }
        foreach ($byBranch as $branch => $counts) {
            $labels[] = $branch;
            $row = [$branch];
            foreach ($statuses as $k => $label) {
                $val = $counts[$k] ?? 0;
                $row[] = $val;
                $series[$k]['data'][] = $val;
            }
            $tableRows[] = $row;
        }
        return [
            'columns' => array_merge(['شعبه'], array_values($statuses)),
            'rows' => $tableRows,
            'chart' => ['type' => 'bar', 'labels' => $labels, 'series' => array_values($series)],
        ];
    }

    private static function reportsTrend(array $filters)
    {
        $type = $filters['type'] ?? 'learner';
        $table = $type === 'teacher' ? 'teacher_weekly_reports' : 'quran_learner_weekly_reports';
        [$dateClause, $dateParams] = self::dateRangeClause($filters);

        $sql = "SELECT DATE_FORMAT(report_date, '%Y-%m') AS ym, COUNT(*) AS c, AVG(score) AS avg_score, SUM(memorized_pages) AS pages
                FROM `" . Database::table($table) . "` WHERE deleted_at IS NULL" . $dateClause;
        $params = $dateParams;
        if (!empty($filters['branch_id'])) {
            $sql .= ' AND branch_id = :branch_id';
            $params['branch_id'] = $filters['branch_id'];
        }
        $sql .= ' GROUP BY ym ORDER BY ym';
        $rows = Database::fetchAll($sql, $params);

        $labels = [];
        $counts = [];
        $avgScores = [];
        $pages = [];
        $tableRows = [];
        foreach ($rows as $r) {
            $labels[] = $r['ym'];
            $counts[] = (int) $r['c'];
            $avgScores[] = $r['avg_score'] !== null ? round((float) $r['avg_score'], 1) : null;
            $pages[] = (float) $r['pages'];
            $tableRows[] = [$r['ym'], (int) $r['c'], $r['avg_score'] !== null ? round((float) $r['avg_score'], 1) : '-', (float) $r['pages']];
        }
        return [
            'columns' => ['ماه', 'تعداد گزارش', 'میانگین نمره', 'مجموع صفحات حفظ‌شده'],
            'rows' => $tableRows,
            'chart' => ['type' => 'line', 'labels' => $labels, 'series' => [
                ['name' => 'تعداد گزارش', 'data' => $counts],
                ['name' => 'میانگین نمره', 'data' => $avgScores],
            ]],
        ];
    }

    private static function branchComparison()
    {
        $sql = "SELECT b.id, b.name,
                (SELECT COUNT(*) FROM `" . Database::table('users') . "` u WHERE u.branch_id = b.id AND u.deleted_at IS NULL) AS user_count,
                (SELECT COUNT(*) FROM `" . Database::table('quran_learner_weekly_reports') . "` r WHERE r.branch_id = b.id AND r.deleted_at IS NULL) AS learner_reports,
                (SELECT COUNT(*) FROM `" . Database::table('teacher_weekly_reports') . "` r WHERE r.branch_id = b.id AND r.deleted_at IS NULL) AS teacher_reports
                FROM `" . Database::table('branches') . "` b WHERE b.deleted_at IS NULL ORDER BY b.name";
        $rows = Database::fetchAll($sql);

        $labels = [];
        $users = [];
        $lreports = [];
        $treports = [];
        $tableRows = [];
        foreach ($rows as $r) {
            $labels[] = $r['name'];
            $users[] = (int) $r['user_count'];
            $lreports[] = (int) $r['learner_reports'];
            $treports[] = (int) $r['teacher_reports'];
            $tableRows[] = [$r['name'], (int) $r['user_count'], (int) $r['learner_reports'], (int) $r['teacher_reports']];
        }
        return [
            'columns' => ['شعبه', 'تعداد کاربران', 'گزارش قرآن‌آموزان', 'گزارش مربیان'],
            'rows' => $tableRows,
            'chart' => ['type' => 'bar', 'labels' => $labels, 'series' => [
                ['name' => 'کاربران', 'data' => $users],
                ['name' => 'گزارش قرآن‌آموزان', 'data' => $lreports],
                ['name' => 'گزارش مربیان', 'data' => $treports],
            ]],
        ];
    }

    private static function attendanceSummary(array $filters)
    {
        $type = $filters['type'] ?? 'learner';
        $table = $type === 'teacher' ? 'teacher_weekly_reports' : 'quran_learner_weekly_reports';
        [$dateClause, $dateParams] = self::dateRangeClause($filters);

        $sql = "SELECT attendance_status, COUNT(*) AS c FROM `" . Database::table($table) . "` WHERE deleted_at IS NULL" . $dateClause;
        $params = $dateParams;
        if (!empty($filters['branch_id'])) {
            $sql .= ' AND branch_id = :branch_id';
            $params['branch_id'] = $filters['branch_id'];
        }
        $sql .= ' GROUP BY attendance_status';
        $rows = Database::fetchAll($sql, $params);

        $labelsMap = ['present' => 'حاضر', 'excused_absence' => 'غیبت موجه', 'unexcused_absence' => 'غیبت غیرموجه'];
        $counts = ['present' => 0, 'excused_absence' => 0, 'unexcused_absence' => 0];
        foreach ($rows as $r) {
            $counts[$r['attendance_status']] = (int) $r['c'];
        }
        $tableRows = [];
        $labels = [];
        $data = [];
        foreach ($labelsMap as $k => $label) {
            $tableRows[] = [$label, $counts[$k]];
            $labels[] = $label;
            $data[] = $counts[$k];
        }
        return [
            'columns' => ['وضعیت حضور', 'تعداد'],
            'rows' => $tableRows,
            'chart' => ['type' => 'pie', 'labels' => $labels, 'series' => [['name' => 'تعداد', 'data' => $data]]],
        ];
    }

    private static function scoreDistribution(array $filters)
    {
        $type = $filters['type'] ?? 'learner';
        $table = $type === 'teacher' ? 'teacher_weekly_reports' : 'quran_learner_weekly_reports';
        [$dateClause, $dateParams] = self::dateRangeClause($filters);

        $sql = "SELECT score FROM `" . Database::table($table) . "` WHERE deleted_at IS NULL AND score IS NOT NULL" . $dateClause;
        $params = $dateParams;
        if (!empty($filters['branch_id'])) {
            $sql .= ' AND branch_id = :branch_id';
            $params['branch_id'] = $filters['branch_id'];
        }
        $rows = Database::fetchAll($sql, $params);

        $buckets = ['۰ تا ۵۹' => 0, '۶۰ تا ۶۹' => 0, '۷۰ تا ۷۹' => 0, '۸۰ تا ۸۹' => 0, '۹۰ تا ۱۰۰' => 0];
        foreach ($rows as $r) {
            $s = (float) $r['score'];
            if ($s < 60) {
                $buckets['۰ تا ۵۹']++;
            } elseif ($s < 70) {
                $buckets['۶۰ تا ۶۹']++;
            } elseif ($s < 80) {
                $buckets['۷۰ تا ۷۹']++;
            } elseif ($s < 90) {
                $buckets['۸۰ تا ۸۹']++;
            } else {
                $buckets['۹۰ تا ۱۰۰']++;
            }
        }
        $tableRows = [];
        $labels = [];
        $data = [];
        foreach ($buckets as $label => $count) {
            $tableRows[] = [$label, $count];
            $labels[] = $label;
            $data[] = $count;
        }
        return [
            'columns' => ['بازه نمره', 'تعداد'],
            'rows' => $tableRows,
            'chart' => ['type' => 'bar', 'labels' => $labels, 'series' => [['name' => 'تعداد', 'data' => $data]]],
        ];
    }

    private static function growthTrend(array $filters)
    {
        $months = $filters['months'] ?? 6;
        $sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS c
                FROM `" . Database::table('users') . "`
                WHERE deleted_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL :m MONTH)
                GROUP BY ym ORDER BY ym";
        $rows = Database::fetchAll($sql, ['m' => $months]);

        $labels = [];
        $data = [];
        $tableRows = [];
        foreach ($rows as $r) {
            $labels[] = $r['ym'];
            $data[] = (int) $r['c'];
            $tableRows[] = [$r['ym'], (int) $r['c']];
        }
        return [
            'columns' => ['ماه', 'کاربران جدید'],
            'rows' => $tableRows,
            'chart' => ['type' => 'line', 'labels' => $labels, 'series' => [['name' => 'کاربران جدید', 'data' => $data]]],
        ];
    }

    private static function blogAiStats()
    {
        $jobsTable = Database::table('ai_generation_jobs');
        $rows = Database::fetchAll("SELECT status, COUNT(*) AS c FROM `$jobsTable` GROUP BY status");
        $labelsMap = ['pending' => 'در انتظار', 'processing' => 'در حال پردازش', 'completed' => 'تکمیل‌شده', 'failed' => 'ناموفق', 'cancelled' => 'لغوشده', 'needs_review' => 'نیاز به بازبینی'];
        $counts = array_fill_keys(array_keys($labelsMap), 0);
        foreach ($rows as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']] = (int) $r['c'];
            }
        }
        $publishedCount = Database::fetchOne(
            "SELECT COUNT(*) AS c FROM `" . Database::table('blog_articles') . "` WHERE status = 'published' AND deleted_at IS NULL"
        );

        $tableRows = [];
        $labels = [];
        $data = [];
        foreach ($labelsMap as $k => $label) {
            $tableRows[] = [$label, $counts[$k]];
            $labels[] = $label;
            $data[] = $counts[$k];
        }
        $tableRows[] = ['مقالات منتشرشده', (int) ($publishedCount['c'] ?? 0)];

        return [
            'columns' => ['وضعیت', 'تعداد'],
            'rows' => $tableRows,
            'chart' => ['type' => 'pie', 'labels' => $labels, 'series' => [['name' => 'تعداد', 'data' => $data]]],
        ];
    }

    private static function defaultTitle($reportType)
    {
        $titles = [
            'users_summary' => 'خلاصه وضعیت کاربران',
            'reports_trend' => 'روند گزارش‌های هفتگی',
            'branch_comparison' => 'مقایسه شعبه‌ها',
            'attendance_summary' => 'خلاصه حضور و غیاب',
            'score_distribution' => 'توزیع نمرات',
            'growth_trend' => 'روند رشد کاربران',
            'blog_ai_stats' => 'آمار بلاگ و هوش مصنوعی',
        ];
        return $titles[$reportType] ?? 'گزارش';
    }

    private static function systemPrompt()
    {
        return "شما دستیار گزارش‌گیری تشکل قرآنی حافظان صادق هستید. کاربر (مسئول تشکل) سوالات آماری می‌پرسد.\n"
            . "شما هرگز مستقیم به دیتابیس دسترسی ندارید؛ فقط باید یکی از این ۷ نوع گزارش را انتخاب کنید:\n"
            . "1. users_summary (فیلتر اختیاری: branch_id) - وضعیت کاربران به تفکیک شعبه\n"
            . "2. reports_trend (فیلتر: type=learner|teacher, branch_id, date_from=YYYY-MM-DD, date_to) - روند ماهانه گزارش‌های هفتگی\n"
            . "3. branch_comparison (بدون فیلتر) - مقایسه شعبه‌ها\n"
            . "4. attendance_summary (فیلتر: type=learner|teacher, branch_id, date_from, date_to) - خلاصه حضور و غیاب\n"
            . "5. score_distribution (فیلتر: type=learner|teacher, branch_id, date_from, date_to) - توزیع نمرات\n"
            . "6. growth_trend (فیلتر: months=عدد) - روند رشد تعداد کاربران جدید\n"
            . "7. blog_ai_stats (بدون فیلتر) - آمار وضعیت تولید محتوای هوش مصنوعی و مقالات منتشرشده\n"
            . "پاسخ شما باید *فقط* یک شیء JSON معتبر با این ساختار دقیق باشد، بدون هیچ متن اضافه:\n"
            . '{"report_type":"یکی از ۷ کلید بالا","filters":{...},"chart_type":"bar|line|pie|table","title":"عنوان فارسی گزارش","reply_text":"یک جمله دوستانه فارسی که به سوال کاربر پاسخ می‌دهد و گزارش را معرفی می‌کند"}' . "\n"
            . "اگر سوال کاربر با هیچ‌کدام از این ۷ گزارش مرتبط نبود، report_type را null بگذارید و در reply_text به فارسی توضیح بده که چه نوع سوالاتی را می‌توانی پاسخ دهی.";
    }
}
