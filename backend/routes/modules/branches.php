<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\BranchController;

$router->get('/public/branches', [BranchController::class, 'publicList']);
$router->get('/branches', [BranchController::class, 'index'], [Mw::auth()]);
$router->get('/branches/{id}', [BranchController::class, 'show'], [Mw::auth()]);
$router->post('/branches', [BranchController::class, 'store'], [Mw::auth(), Mw::permission('manage_branches')]);
$router->put('/branches/{id}', [BranchController::class, 'update'], [Mw::auth(), Mw::permission('manage_branches')]);
$router->delete('/branches/{id}', [BranchController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_branches')]);
