<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\NotificationController;

$router->get('/notifications', [NotificationController::class, 'index'], [Mw::authAny()]);
$router->get('/notifications/unread-count', [NotificationController::class, 'unreadCount'], [Mw::authAny()]);
$router->post('/notifications/{id}/read', [NotificationController::class, 'markRead'], [Mw::authAny()]);
$router->post('/notifications/read-all', [NotificationController::class, 'markAllRead'], [Mw::authAny()]);
