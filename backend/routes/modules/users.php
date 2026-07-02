<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\RoleController;

$router->get('/roles', [RoleController::class, 'index'], [Mw::auth()]);

$router->get('/users', [UserController::class, 'index'], [Mw::auth(), Mw::permission('manage_users')]);
$router->get('/users/pending', [UserController::class, 'pending'], [Mw::auth(), Mw::permission('approve_users')]);
$router->get('/users/export', [UserController::class, 'export'], [Mw::auth(), Mw::permission('manage_users')]);
$router->post('/users', [UserController::class, 'store'], [Mw::auth()]);
$router->get('/users/{id}', [UserController::class, 'show'], [Mw::auth()]);
$router->put('/users/{id}', [UserController::class, 'update'], [Mw::auth()]);
$router->delete('/users/{id}', [UserController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_users')]);
$router->post('/users/{id}/restore', [UserController::class, 'restore'], [Mw::auth(), Mw::permission('manage_users')]);
$router->post('/users/{id}/approve', [UserController::class, 'approve'], [Mw::auth(), Mw::permission('approve_users')]);
$router->post('/users/{id}/reject', [UserController::class, 'reject'], [Mw::auth(), Mw::permission('approve_users')]);
$router->post('/users/{id}/deactivate', [UserController::class, 'deactivate'], [Mw::auth(), Mw::permission('manage_users')]);
$router->post('/users/{id}/activate', [UserController::class, 'activate'], [Mw::auth(), Mw::permission('manage_users')]);
$router->post('/users/{id}/roles', [UserController::class, 'assignRoles'], [Mw::auth(), Mw::permission('manage_roles')]);
$router->post('/users/{id}/branch', [UserController::class, 'changeBranch'], [Mw::auth()]);
$router->post('/users/{id}/reset-password', [UserController::class, 'resetPassword'], [Mw::auth(), Mw::permission('manage_users')]);
