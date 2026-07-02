<?php

use App\Core\Database;

/**
 * داده‌های اولیه: نقش‌ها، مجوزها، بخش‌های صفحه اصلی، تنظیمات سایت/سئو/AI پیش‌فرض.
 * فقط یک‌بار توسط نصاب اجرا می‌شود.
 */
function seed_initial_data()
{
    $rolesTable = Database::table('roles');
    $permissionsTable = Database::table('permissions');
    $rolePermTable = Database::table('role_permissions');

    $roles = [
        ['slug' => 'organization_manager', 'name_fa' => 'مسئول تشکل', 'description' => 'دسترسی کامل به کل سیستم'],
        ['slug' => 'branch_manager', 'name_fa' => 'مسئول شعبه', 'description' => 'مدیریت شعبه مربوطه'],
        ['slug' => 'teacher', 'name_fa' => 'مربی', 'description' => 'مربی قرآن'],
        ['slug' => 'quran_learner', 'name_fa' => 'قرآن‌آموز', 'description' => 'دانش‌آموز حفظ قرآن'],
    ];
    $roleIds = [];
    foreach ($roles as $role) {
        $id = Database::insertGetId(
            "INSERT INTO `$rolesTable` (slug, name_fa, description) VALUES (:slug, :name, :desc)",
            ['slug' => $role['slug'], 'name' => $role['name_fa'], 'desc' => $role['description']]
        );
        $roleIds[$role['slug']] = $id;
    }

    $permissions = [
        ['manage_users', 'مدیریت کاربران', 'users'],
        ['approve_users', 'تایید/رد ثبت‌نام‌ها', 'users'],
        ['manage_branches', 'مدیریت شعبه‌ها', 'branches'],
        ['manage_roles', 'مدیریت نقش‌ها', 'users'],
        ['manage_learner_reports', 'مدیریت گزارش‌های قرآن‌آموز', 'reports'],
        ['submit_own_learner_report', 'ثبت گزارش هفتگی شخصی', 'reports'],
        ['manage_teacher_reports', 'مدیریت گزارش‌های مربی', 'reports'],
        ['submit_own_teacher_report', 'ثبت گزارش هفتگی مربی', 'reports'],
        ['manage_assignments', 'تخصیص مربی به قرآن‌آموز', 'reports'],
        ['manage_cms', 'مدیریت محتوای سایت', 'cms'],
        ['manage_gallery', 'مدیریت گالری', 'cms'],
        ['manage_blog', 'مدیریت بلاگ', 'blog'],
        ['manage_ai_settings', 'مدیریت تنظیمات هوش مصنوعی', 'ai'],
        ['view_audit_log', 'مشاهده لاگ فعالیت‌ها', 'audit'],
        ['manage_settings', 'مدیریت تنظیمات کلی/سئو', 'settings'],
        ['export_reports', 'خروجی اکسل/PDF گزارش‌ها', 'reports'],
    ];
    $permIds = [];
    foreach ($permissions as [$slug, $name, $group]) {
        $id = Database::insertGetId(
            "INSERT INTO `$permissionsTable` (slug, name_fa, group_name) VALUES (:slug, :name, :group)",
            ['slug' => $slug, 'name' => $name, 'group' => $group]
        );
        $permIds[$slug] = $id;
    }

    $grants = [
        'organization_manager' => array_keys($permIds),
        'branch_manager' => [
            'manage_users', 'approve_users', 'manage_learner_reports', 'manage_teacher_reports',
            'manage_assignments', 'export_reports', 'view_audit_log',
        ],
        'teacher' => ['submit_own_teacher_report', 'manage_learner_reports', 'export_reports'],
        'quran_learner' => ['submit_own_learner_report'],
    ];
    foreach ($grants as $roleSlug => $permSlugs) {
        foreach ($permSlugs as $permSlug) {
            Database::query(
                "INSERT IGNORE INTO `$rolePermTable` (role_id, permission_id) VALUES (:r, :p)",
                ['r' => $roleIds[$roleSlug], 'p' => $permIds[$permSlug]]
            );
        }
    }

    // بخش‌های پیش‌فرض صفحه اصلی
    $sectionsTable = Database::table('homepage_sections');
    $sectionTrTable = Database::table('homepage_section_translations');
    $sections = [
        ['key_name' => 'hero', 'type' => 'hero', 'order' => 1, 'fa' => ['title' => 'تشکل قرآنی حافظان صادق', 'subtitle' => 'همراه شما در مسیر حفظ و فهم قرآن کریم']],
        ['key_name' => 'about', 'type' => 'about', 'order' => 2, 'fa' => ['title' => 'درباره ما', 'body' => 'تشکل قرآنی حافظان صادق با هدف ترویج حفظ و آموزش قرآن کریم فعالیت می‌کند.']],
        ['key_name' => 'services', 'type' => 'services', 'order' => 3, 'fa' => ['title' => 'خدمات و برنامه‌ها']],
        ['key_name' => 'stats', 'type' => 'stats', 'order' => 4, 'fa' => ['title' => 'آمار تشکل']],
        ['key_name' => 'news', 'type' => 'news', 'order' => 5, 'fa' => ['title' => 'اخبار و اطلاعیه‌ها']],
        ['key_name' => 'blog', 'type' => 'blog', 'order' => 6, 'fa' => ['title' => 'مقالات وبلاگ']],
        ['key_name' => 'gallery', 'type' => 'gallery', 'order' => 7, 'fa' => ['title' => 'گالری تصاویر']],
        ['key_name' => 'contact', 'type' => 'contact', 'order' => 8, 'fa' => ['title' => 'ارتباط با ما']],
    ];
    foreach ($sections as $section) {
        $id = Database::insertGetId(
            "INSERT INTO `$sectionsTable` (key_name, type, is_enabled, sort_order) VALUES (:k, :t, 1, :o)",
            ['k' => $section['key_name'], 't' => $section['type'], 'o' => $section['order']]
        );
        Database::query(
            "INSERT INTO `$sectionTrTable` (section_id, locale, title, subtitle, body) VALUES (:id, 'fa', :title, :subtitle, :body)",
            [
                'id' => $id,
                'title' => $section['fa']['title'] ?? null,
                'subtitle' => $section['fa']['subtitle'] ?? null,
                'body' => $section['fa']['body'] ?? null,
            ]
        );
    }

    // تنظیمات سئو پیش‌فرض
    $seoTable = Database::table('seo_settings');
    foreach (['global', 'homepage', 'blog_default'] as $scope) {
        Database::query(
            "INSERT INTO `$seoTable` (scope, meta_title_template, meta_description, sitemap_enabled) VALUES (:s, :t, :d, 1)",
            ['s' => $scope, 't' => '%title% | تشکل قرآنی حافظان صادق', 'd' => 'تشکل قرآنی حافظان صادق']
        );
    }

    // تنظیمات AI پیش‌فرض (کلید API خالی - باید توسط مدیر تنظیم شود)
    $aiTable = Database::table('ai_settings');
    Database::query(
        "INSERT INTO `$aiTable` (id, base_url, text_model, image_model, default_language)
         VALUES (1, 'https://api.openai.com/v1', 'gpt-4o-mini', 'gpt-image-1', 'fa')"
    );

    // وضعیت نصب (رکورد نهایی توسط installer/index.php بعد از موفقیت کامل true می‌شود)
    $installerTable = Database::table('installer_state');
    Database::query("INSERT INTO `$installerTable` (id, is_installed) VALUES (1, 0)");
}
