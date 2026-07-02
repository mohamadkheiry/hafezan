<?php

namespace App\Services;

use App\Core\Database;

/**
 * کلاینت ساده مبتنی بر cURL برای APIهای سازگار با OpenAI (chat completions / image generation).
 * هیچ وابستگی خارجی ندارد - فقط توابع curl_* بومی PHP.
 * تنظیمات از جدول ai_settings (ردیف id=1) خوانده می‌شود.
 */
class OpenAiClient
{
    private $apiKey;
    private $baseUrl;
    private $textModel;
    private $imageModel;
    private $maxTokens;
    private $temperature;
    private $timeoutSeconds;
    private $retryCount;

    public function __construct(array $settings = null)
    {
        if ($settings === null) {
            $settings = self::loadSettings();
        }
        $this->apiKey = $settings['api_key'] ?? '';
        $this->baseUrl = rtrim($settings['base_url'] ?? 'https://api.openai.com/v1', '/');
        $this->textModel = $settings['text_model'] ?? 'gpt-4o-mini';
        $this->imageModel = $settings['image_model'] ?? 'gpt-image-1';
        $this->maxTokens = (int) ($settings['max_tokens'] ?? 2000);
        $this->temperature = (float) ($settings['temperature'] ?? 0.7);
        $this->timeoutSeconds = (int) ($settings['timeout_seconds'] ?? 90);
        $this->retryCount = (int) ($settings['retry_count'] ?? 2);
    }

    public static function loadSettings()
    {
        $table = Database::table('ai_settings');
        $row = Database::fetchOne("SELECT * FROM `$table` WHERE id = 1 LIMIT 1");
        return $row ?: [];
    }

    /**
     * ارسال درخواست chat completion و بازگرداندن محتوای JSON دیکد شده پاسخ مدل.
     * @param array $messages [['role'=>'system'|'user','content'=>'...'], ...]
     * @param array $opts ['model', 'max_tokens', 'temperature']
     * @return array محتوای JSON دیکدشده پاسخ
     * @throws \Exception
     */
    public function chatComplete(array $messages, array $opts = [])
    {
        $payload = [
            'model' => $opts['model'] ?? $this->textModel,
            'messages' => $messages,
            'max_tokens' => (int) ($opts['max_tokens'] ?? $this->maxTokens),
            'temperature' => (float) ($opts['temperature'] ?? $this->temperature),
            'response_format' => ['type' => 'json_object'],
        ];

        $result = $this->request('POST', '/chat/completions', $payload);
        $content = $result['choices'][0]['message']['content'] ?? null;
        if ($content === null) {
            throw new \Exception('پاسخ سرویس هوش مصنوعی فاقد محتوای معتبر بود.');
        }
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new \Exception('پاسخ سرویس هوش مصنوعی به فرمت JSON معتبر نبود.');
        }
        return $decoded;
    }

    /**
     * تولید تصویر و بازگرداندن محتوای باینری خام.
     * @return string
     * @throws \Exception
     */
    public function generateImage($prompt, array $opts = [])
    {
        $payload = [
            'model' => $opts['model'] ?? $this->imageModel,
            'prompt' => $prompt,
            'n' => 1,
            'size' => $opts['size'] ?? '1024x1024',
        ];

        $result = $this->request('POST', '/images/generations', $payload);
        $item = $result['data'][0] ?? null;
        if (!$item) {
            throw new \Exception('پاسخ سرویس تولید تصویر فاقد داده معتبر بود.');
        }

        if (!empty($item['b64_json'])) {
            $binary = base64_decode($item['b64_json'], true);
            if ($binary === false) {
                throw new \Exception('محتوای base64 تصویر قابل دیکد کردن نبود.');
            }
            return $binary;
        }

        if (!empty($item['url'])) {
            return $this->downloadBinary($item['url']);
        }

        throw new \Exception('پاسخ سرویس تولید تصویر شامل داده تصویر نبود.');
    }

    private function downloadBinary($url)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno !== 0 || $body === false) {
            throw new \Exception('دریافت فایل تصویر از سرویس خارجی با خطا مواجه شد.');
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \Exception('دریافت فایل تصویر از سرویس خارجی ناموفق بود (کد ' . $httpCode . ').');
        }
        return $body;
    }

    /**
     * ارسال درخواست HTTP با retry روی خطاهای شبکه/5xx (نه 4xx).
     * کلید API هرگز در پیام خطا درج نمی‌شود.
     */
    private function request($method, $path, array $payload)
    {
        if (empty($this->apiKey)) {
            throw new \Exception('کلید API سرویس هوش مصنوعی تنظیم نشده است.');
        }

        $url = $this->baseUrl . $path;
        $attempts = max(1, $this->retryCount + 1);
        $lastError = null;

        for ($i = 0; $i < $attempts; $i++) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeoutSeconds);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->apiKey,
            ]);

            $body = curl_exec($ch);
            $errno = curl_errno($ch);
            $curlErrorMsg = $errno !== 0 ? 'خطای اتصال شبکه به سرویس هوش مصنوعی.' : null;
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0) {
                $lastError = $curlErrorMsg;
                continue; // network error -> retry
            }

            if ($httpCode >= 200 && $httpCode < 300) {
                $decoded = json_decode($body, true);
                if (!is_array($decoded)) {
                    throw new \Exception('پاسخ سرویس هوش مصنوعی قابل تفسیر نبود.');
                }
                return $decoded;
            }

            if ($httpCode >= 500) {
                $lastError = 'سرویس هوش مصنوعی موقتاً در دسترس نیست (کد ' . $httpCode . ').';
                continue; // 5xx -> retry
            }

            // 4xx: do not retry
            $errMsg = 'درخواست به سرویس هوش مصنوعی رد شد (کد ' . $httpCode . ').';
            $decodedBody = json_decode($body, true);
            if (is_array($decodedBody) && !empty($decodedBody['error']['message'])) {
                $errMsg .= ' ' . $decodedBody['error']['message'];
            }
            throw new \Exception($errMsg);
        }

        throw new \Exception($lastError ?: 'ارتباط با سرویس هوش مصنوعی پس از چند تلاش ناموفق بود.');
    }
}
