<?php
/** @var \App\Core\Router $router */

use App\Http\Controllers\Api\V1\AiSettingsController;
use App\Http\Controllers\Api\V1\AiPromptTemplateController;
use App\Http\Controllers\Api\V1\AiGenerationController;
use App\Http\Controllers\Api\V1\AiChatController;
use App\Core\Mw;

// --- تنظیمات هوش مصنوعی ---
$router->get('/ai-settings', [AiSettingsController::class, 'show'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->put('/ai-settings', [AiSettingsController::class, 'update'], [Mw::auth(), Mw::permission('manage_ai_settings')]);

// --- قالب‌های پرامپت ---
$router->get('/ai-prompt-templates', [AiPromptTemplateController::class, 'index'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->post('/ai-prompt-templates', [AiPromptTemplateController::class, 'store'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->get('/ai-prompt-templates/{id}', [AiPromptTemplateController::class, 'show'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->put('/ai-prompt-templates/{id}', [AiPromptTemplateController::class, 'update'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->delete('/ai-prompt-templates/{id}', [AiPromptTemplateController::class, 'destroy'], [Mw::auth(), Mw::permission('manage_ai_settings')]);

// --- job های تولید محتوا ---
$router->get('/ai-jobs', [AiGenerationController::class, 'index'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->get('/ai-jobs/{id}', [AiGenerationController::class, 'show'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->post('/ai-jobs/{id}/retry', [AiGenerationController::class, 'retry'], [Mw::auth(), Mw::permission('manage_ai_settings')]);
$router->post('/ai-jobs/{id}/cancel', [AiGenerationController::class, 'cancel'], [Mw::auth(), Mw::permission('manage_ai_settings')]);

// --- گزارش‌گیر هوشمند (چت با هوش مصنوعی) - فقط مسئول تشکل ---
$router->post('/ai/chat', [AiChatController::class, 'ask'], [Mw::auth(), Mw::role('organization_manager')]);
$router->post('/ai/chat/export', [AiChatController::class, 'export'], [Mw::auth(), Mw::role('organization_manager')]);
