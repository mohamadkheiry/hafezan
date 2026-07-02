<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\QueryBuilder;
use App\Core\Database;
use App\Core\AuditLogger;

class AiSettingsController extends Controller
{
    public function show(Request $request)
    {
        $settings = $this->loadSettings();
        $settings['api_key'] = $this->maskApiKey($settings['api_key'] ?? null);
        Response::success($settings);
    }

    public function update(Request $request)
    {
        $existing = $this->loadSettings();

        $data = $this->validate($request, [
            'api_key' => 'nullable|string|max:1000',
            'base_url' => 'nullable|string|max:255',
            'text_model' => 'nullable|string|max:100',
            'image_model' => 'nullable|string|max:100',
            'chat_model' => 'nullable|string|max:100',
            'max_tokens' => 'nullable|integer|min:1',
            'temperature' => 'nullable|numeric|min:0|max:2',
            'default_language' => 'nullable|string|max:5',
            'timeout_seconds' => 'nullable|integer|min:1',
            'retry_count' => 'nullable|integer|min:0|max:10',
            'auto_publish' => 'nullable|in:0,1',
            'default_images_per_article' => 'nullable|integer|min:0|max:10',
            'system_prompt' => 'nullable|string',
            'article_prompt_template' => 'nullable|string',
            'seo_prompt_template' => 'nullable|string',
            'image_prompt_template' => 'nullable|string',
        ]);

        $update = [];
        $fields = [
            'base_url', 'text_model', 'image_model', 'chat_model', 'max_tokens', 'temperature', 'default_language',
            'timeout_seconds', 'retry_count', 'auto_publish', 'default_images_per_article',
            'system_prompt', 'article_prompt_template', 'seo_prompt_template', 'image_prompt_template',
        ];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                $update[$f] = $data[$f];
            }
        }

        // اگر api_key خالی/ارسال‌نشده باشد، مقدار قبلی حفظ می‌شود (هرگز با خالی رونویسی نمی‌شود).
        if (!empty($data['api_key'])) {
            $update['api_key'] = $data['api_key'];
        }

        $user = $this->currentUser();
        $update['updated_by'] = $user ? $user['id'] : null;
        $update['updated_at'] = date('Y-m-d H:i:s');

        $table = Database::table('ai_settings');
        $exists = Database::fetchOne("SELECT id FROM `$table` WHERE id = 1");
        if ($exists) {
            QueryBuilder::update($table, 1, $update);
        } else {
            $update['id'] = 1;
            QueryBuilder::insert($table, $update);
        }

        // رمزهای واقعی هرگز در audit log ثبت نمی‌شوند - به جای مقدار واقعی "***" ثبت می‌شود.
        $redactedPrevious = $existing;
        $redactedNew = $update;
        if (array_key_exists('api_key', $redactedPrevious)) {
            $redactedPrevious['api_key'] = empty($redactedPrevious['api_key']) ? '' : '***';
        }
        if (array_key_exists('api_key', $redactedNew)) {
            $redactedNew['api_key'] = '***';
        }

        AuditLogger::log('ai_settings.update', 'ai_settings', 1, $redactedPrevious, $redactedNew);

        $fresh = $this->loadSettings();
        $fresh['api_key'] = $this->maskApiKey($fresh['api_key'] ?? null);
        Response::success($fresh, 'تنظیمات هوش مصنوعی به‌روزرسانی شد.');
    }

    private function loadSettings()
    {
        $table = Database::table('ai_settings');
        $row = Database::fetchOne("SELECT * FROM `$table` WHERE id = 1 LIMIT 1");
        return $row ?: [];
    }

    /**
     * کلید API هرگز به صورت کامل بازگردانده نمی‌شود - فقط چهار کاراکتر آخر نمایش داده می‌شود.
     */
    private function maskApiKey($apiKey)
    {
        if (empty($apiKey)) {
            return '';
        }
        $len = strlen($apiKey);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return 'sk-...' . substr($apiKey, -4);
    }
}
