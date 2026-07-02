<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\LearnerReportController;
use App\Http\Controllers\Api\V1\TeacherReportController;
use App\Http\Controllers\Api\V1\AssignmentController;

// گزارش‌های هفتگی قرآن‌آموز
$router->get('/learner-reports', [LearnerReportController::class, 'index'], [Mw::auth()]);
$router->get('/learner-reports/export', [LearnerReportController::class, 'export'], [Mw::auth(), Mw::permission('export_reports')]);
$router->get('/learner-reports/{learnerId}/print-card', [LearnerReportController::class, 'printCard'], [Mw::auth()]);
$router->post('/learner-reports', [LearnerReportController::class, 'store'], [Mw::auth()]);
$router->get('/learner-reports/{id}', [LearnerReportController::class, 'show'], [Mw::auth()]);
$router->put('/learner-reports/{id}', [LearnerReportController::class, 'update'], [Mw::auth()]);
$router->delete('/learner-reports/{id}', [LearnerReportController::class, 'destroy'], [Mw::auth()]);
$router->post('/learner-reports/{id}/restore', [LearnerReportController::class, 'restore'], [Mw::auth(), Mw::permission('manage_learner_reports')]);

// گزارش‌های هفتگی مربی
$router->get('/teacher-reports', [TeacherReportController::class, 'index'], [Mw::auth()]);
$router->get('/teacher-reports/export', [TeacherReportController::class, 'export'], [Mw::auth(), Mw::permission('export_reports')]);
$router->post('/teacher-reports', [TeacherReportController::class, 'store'], [Mw::auth()]);
$router->get('/teacher-reports/{id}', [TeacherReportController::class, 'show'], [Mw::auth()]);
$router->put('/teacher-reports/{id}', [TeacherReportController::class, 'update'], [Mw::auth()]);
$router->delete('/teacher-reports/{id}', [TeacherReportController::class, 'destroy'], [Mw::auth()]);
$router->post('/teacher-reports/{id}/restore', [TeacherReportController::class, 'restore'], [Mw::auth(), Mw::permission('manage_teacher_reports')]);

// تخصیص مربی به قرآن‌آموز
$router->get('/assignments', [AssignmentController::class, 'index'], [Mw::auth()]);
$router->get('/assignments/history', [AssignmentController::class, 'history'], [Mw::auth()]);
$router->post('/assignments', [AssignmentController::class, 'store'], [Mw::auth(), Mw::permission('manage_assignments')]);
$router->post('/assignments/{id}/unassign', [AssignmentController::class, 'unassign'], [Mw::auth(), Mw::permission('manage_assignments')]);
