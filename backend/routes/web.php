<?php
/** @var \App\Core\Router $router */

use App\Core\Response;
use App\Site\Pages;

/**
 * مسیرهای سایت عمومی (فارسی بدون پیشوند، انگلیسی /en، عربی /ar).
 * تمام هندلرها HTML کامل صفحه را رندر می‌کنند (نه JSON) - رندر سمت سرور برای SEO.
 */

$localeMap = ['' => 'fa', 'en' => 'en', 'ar' => 'ar'];

foreach ($localeMap as $prefix => $locale) {
    $localePrefix = $prefix ? '/' . $prefix : '';

    $router->get($localePrefix . '/', function ($request) use ($locale) {
        Response::html(Pages::home($locale));
    });

    $router->get($localePrefix . '/news', function ($request) use ($locale) {
        $page = max(1, (int) $request->query('page', 1));
        Response::html(Pages::newsList($locale, $page));
    });

    $router->get($localePrefix . '/news/{slug}', function ($request) use ($locale) {
        $slug = (string) $request->param('slug');
        $html = Pages::newsDetail($locale, $slug);
        if ($html === null) {
            Response::html(Pages::notFound($locale), 404);
            return;
        }
        Response::html($html);
    });

    $router->get($localePrefix . '/announcements', function ($request) use ($locale) {
        $page = max(1, (int) $request->query('page', 1));
        Response::html(Pages::announcementsList($locale, $page));
    });

    $router->get($localePrefix . '/announcements/{slug}', function ($request) use ($locale) {
        $slug = (string) $request->param('slug');
        $html = Pages::announcementDetail($locale, $slug);
        if ($html === null) {
            Response::html(Pages::notFound($locale), 404);
            return;
        }
        Response::html($html);
    });

    $router->get($localePrefix . '/blog', function ($request) use ($locale) {
        $page = max(1, (int) $request->query('page', 1));
        $category = $request->query('category');
        $category = $category !== null ? (string) $category : null;
        Response::html(Pages::blogList($locale, $page, $category));
    });

    $router->get($localePrefix . '/blog/{slug}', function ($request) use ($locale) {
        $slug = (string) $request->param('slug');
        $html = Pages::blogDetail($locale, $slug);
        if ($html === null) {
            Response::html(Pages::notFound($locale), 404);
            return;
        }
        Response::html($html);
    });

    $router->get($localePrefix . '/gallery', function ($request) use ($locale) {
        Response::html(Pages::gallery($locale));
    });

    $router->get($localePrefix . '/about', function ($request) use ($locale) {
        $html = Pages::staticPage($locale, 'about', 'about');
        if ($html === null) {
            Response::html(Pages::notFound($locale), 404);
            return;
        }
        Response::html($html);
    });

    $router->get($localePrefix . '/contact', function ($request) use ($locale) {
        $html = Pages::staticPage($locale, 'contact', 'contact');
        if ($html === null) {
            Response::html(Pages::notFound($locale), 404);
            return;
        }
        Response::html($html);
    });
}
