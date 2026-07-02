<?php

/**
 * ثبت‌کننده اصلی مسیرهای API نسخه ۱.
 * هر ماژول فایل مسیر مستقل خودش را در routes/modules/*.php دارد تا توسعه
 * موازی ماژول‌ها بدون تعارض در یک فایل مشترک ممکن باشد.
 * متغیر $router در این فایل از api/index.php در دسترس است.
 */

/** @var \App\Core\Router $router */

$router->group(['prefix' => '/v1'], function ($router) {
    require base_path('routes/modules/auth.php');
    require base_path('routes/modules/users.php');
    require base_path('routes/modules/branches.php');
    require base_path('routes/modules/reports.php');
    require base_path('routes/modules/cms.php');
    require base_path('routes/modules/blog.php');
    require base_path('routes/modules/ai.php');
    require base_path('routes/modules/notifications.php');
    require base_path('routes/modules/audit.php');
    require base_path('routes/modules/dashboard.php');
});
