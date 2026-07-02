<?php
/** @var \App\Core\Router $router */

use App\Http\Controllers\Api\V1\BlogCategoryController;
use App\Http\Controllers\Api\V1\BlogTagController;
use App\Http\Controllers\Api\V1\BlogArticleController;
use App\Http\Controllers\Api\V1\BlogTopicQueueController;
use App\Core\Mw;

// --- دسته‌بندی‌های بلاگ ---
$router->get('/blog-categories', [BlogCategoryController::class, 'index'], [Mw::auth()]);
$router->post('/blog-categories', [BlogCategoryController::class, 'store'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->get('/blog-categories/{id}', [BlogCategoryController::class, 'show'], [Mw::auth()]);
$router->put('/blog-categories/{id}', [BlogCategoryController::class, 'update'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->delete('/blog-categories/{id}', [BlogCategoryController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->post('/blog-categories/{id}/restore', [BlogCategoryController::class, 'restore'], [Mw::auth(), Mw::permission('manage_blog')]);

// --- برچسب‌های بلاگ ---
$router->get('/blog-tags', [BlogTagController::class, 'index'], [Mw::auth()]);
$router->post('/blog-tags', [BlogTagController::class, 'store'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->put('/blog-tags/{id}', [BlogTagController::class, 'update'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->delete('/blog-tags/{id}', [BlogTagController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_blog')]);

// --- مقالات بلاگ ---
$router->get('/blog-articles', [BlogArticleController::class, 'index'], [Mw::auth()]);
$router->post('/blog-articles', [BlogArticleController::class, 'store'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->get('/blog-articles/{id}', [BlogArticleController::class, 'show'], [Mw::auth()]);
$router->put('/blog-articles/{id}', [BlogArticleController::class, 'update'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->delete('/blog-articles/{id}', [BlogArticleController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->post('/blog-articles/{id}/restore', [BlogArticleController::class, 'restore'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->post('/blog-articles/{id}/publish', [BlogArticleController::class, 'publish'], [Mw::auth(), Mw::permission('manage_blog')]);

// --- صف موضوعات تولید محتوا با هوش مصنوعی ---
$router->get('/blog-topics', [BlogTopicQueueController::class, 'index'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->post('/blog-topics', [BlogTopicQueueController::class, 'store'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->put('/blog-topics/{id}', [BlogTopicQueueController::class, 'update'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->delete('/blog-topics/{id}', [BlogTopicQueueController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_blog')]);
$router->post('/blog-topics/{id}/generate', [BlogTopicQueueController::class, 'generate'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
