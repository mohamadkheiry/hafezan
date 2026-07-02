<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\DashboardController;

$router->get('/dashboard', [DashboardController::class, 'index'], [Mw::auth()]);
