<?php

namespace App\Core;

class Response
{
    public static function json($data, $status = 200, array $headers = [])
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function success($data = null, $message = null, $status = 200, array $meta = [])
    {
        $payload = ['ok' => true, 'message' => $message, 'data' => $data];
        if (!empty($meta)) {
            $payload['meta'] = $meta;
        }
        self::json($payload, $status);
    }

    public static function error($message, $status = 400, array $errors = [], $code = null)
    {
        self::json([
            'ok' => false,
            'message' => $message,
            'errors' => $errors,
            'code' => $code,
        ], $status);
    }

    public static function html($content, $status = 200)
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        echo $content;
        exit;
    }

    public static function redirect($url, $status = 302)
    {
        http_response_code($status);
        header('Location: ' . $url);
        exit;
    }
}
