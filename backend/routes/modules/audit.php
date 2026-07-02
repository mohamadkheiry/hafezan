<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\AuditLogController;

$router->get('/audit-logs', [AuditLogController::class, 'index'], [Mw::auth(), Mw::permission('view_audit_log')]);
