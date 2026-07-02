<?php
/** @var \App\Core\Router $router */

use App\Core\Mw;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\RegistrationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\CaptchaController;

$router->get('/captcha', [CaptchaController::class, 'show']);
$router->get('/auth/csrf-token', [AuthController::class, 'csrfToken']);
$router->post('/auth/login', [AuthController::class, 'login'], [Mw::csrf()]);
$router->post('/auth/logout', [AuthController::class, 'logout'], [Mw::authAny()]);
$router->get('/auth/me', [AuthController::class, 'me'], [Mw::authAny()]);
$router->post('/auth/switch-role', [AuthController::class, 'switchRole'], [Mw::auth()]);
$router->post('/auth/change-password', [AuthController::class, 'changePassword'], [Mw::authAny()]);

$router->post('/register', [RegistrationController::class, 'selfRegister'], [Mw::csrf()]);

$router->get('/profile', [ProfileController::class, 'show'], [Mw::authAny()]);
$router->put('/profile', [ProfileController::class, 'update'], [Mw::auth()]);
$router->post('/profile/tajweed-audio', [ProfileController::class, 'uploadTajweedAudio'], [Mw::authAny()]);
