<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\GalleryController;
use App\Http\Controllers\Api\V1\HomepageSectionController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\FontController;
use App\Http\Controllers\Api\V1\NewsController;
use App\Http\Controllers\Api\V1\SeoSettingController;
use App\Http\Controllers\Api\V1\SettingController;
use App\Http\Controllers\Api\V1\StaticPageController;

// آپلود عمومی تصویر (برای cover_media_id / org_logo_media_id / og_image_media_id و مشابه)
$router->post('/media/upload', [MediaController::class, 'upload'], [Mw::auth()]);
$router->post('/media/import-from-url', [MediaController::class, 'importFromUrl'], [Mw::auth()]);
$router->get('/media/{id}', [MediaController::class, 'show'], [Mw::auth()]);

// مدیریت فونت‌های سفارشی (آپلود/فهرست/حذف)
$router->get('/fonts', [FontController::class, 'index'], [Mw::auth()]);
$router->post('/fonts', [FontController::class, 'store'], [Mw::auth(), Mw::permission('manage_settings')]);
$router->delete('/fonts/{id}', [FontController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_settings')]);

// Homepage sections
$router->get('/homepage-sections', [HomepageSectionController::class, 'index'], [Mw::auth()]);
$router->put('/homepage-sections/{id}', [HomepageSectionController::class, 'update'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->post('/homepage-sections/reorder', [HomepageSectionController::class, 'reorder'], [Mw::auth(), Mw::permission('manage_cms')]);

// News
$router->get('/news', [NewsController::class, 'index'], [Mw::auth()]);
$router->post('/news', [NewsController::class, 'store'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->get('/news/{id}', [NewsController::class, 'show'], [Mw::auth()]);
$router->put('/news/{id}', [NewsController::class, 'update'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->delete('/news/{id}', [NewsController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->post('/news/{id}/restore', [NewsController::class, 'restore'], [Mw::auth(), Mw::permission('manage_cms')]);

// Announcements
$router->get('/announcements', [AnnouncementController::class, 'index'], [Mw::auth()]);
$router->post('/announcements', [AnnouncementController::class, 'store'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->get('/announcements/{id}', [AnnouncementController::class, 'show'], [Mw::auth()]);
$router->put('/announcements/{id}', [AnnouncementController::class, 'update'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->delete('/announcements/{id}', [AnnouncementController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->post('/announcements/{id}/restore', [AnnouncementController::class, 'restore'], [Mw::auth(), Mw::permission('manage_cms')]);

// Events
$router->get('/events', [EventController::class, 'index'], [Mw::auth()]);
$router->post('/events', [EventController::class, 'store'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->get('/events/{id}', [EventController::class, 'show'], [Mw::auth()]);
$router->put('/events/{id}', [EventController::class, 'update'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->delete('/events/{id}', [EventController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_cms')]);
$router->post('/events/{id}/restore', [EventController::class, 'restore'], [Mw::auth(), Mw::permission('manage_cms')]);

// Gallery
$router->get('/gallery', [GalleryController::class, 'index'], [Mw::auth()]);
$router->post('/gallery', [GalleryController::class, 'store'], [Mw::auth(), Mw::permission('manage_gallery')]);
$router->put('/gallery/{id}', [GalleryController::class, 'update'], [Mw::auth(), Mw::permission('manage_gallery')]);
$router->delete('/gallery/{id}', [GalleryController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_gallery')]);
$router->post('/gallery/{id}/restore', [GalleryController::class, 'restore'], [Mw::auth(), Mw::permission('manage_gallery')]);
$router->post('/gallery/reorder', [GalleryController::class, 'reorder'], [Mw::auth(), Mw::permission('manage_gallery')]);

// Static pages
$router->get('/pages/{slug}', [StaticPageController::class, 'show'], [Mw::auth()]);
$router->put('/pages/{slug}', [StaticPageController::class, 'update'], [Mw::auth(), Mw::permission('manage_cms')]);

// Site settings
$router->get('/settings', [SettingController::class, 'index'], [Mw::auth()]);
$router->put('/settings', [SettingController::class, 'update'], [Mw::auth(), Mw::permission('manage_settings')]);

// SEO settings
$router->get('/seo-settings/{scope}', [SeoSettingController::class, 'show'], [Mw::auth()]);
$router->put('/seo-settings/{scope}', [SeoSettingController::class, 'update'], [Mw::auth(), Mw::permission('manage_settings')]);
