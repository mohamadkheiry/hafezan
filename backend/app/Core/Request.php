<?php

namespace App\Core;

class Request
{
    private $method;
    private $params = [];   // route params ({id} etc.)
    private $query = [];
    private $body = [];
    private $files = [];
    private $headers = [];

    private $routeRaw = '';

    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $this->query = $_GET;
        $this->routeRaw = (string) ($this->query['__route'] ?? '');
        unset($this->query['__route']);
        $this->files = $_FILES;
        $this->headers = $this->collectHeaders();
        $this->body = $this->parseBody();
    }

    /** مسیر خام گرفته‌شده از .htaccess (پارامتر __route)، پیش از حذف از query() */
    public function routePath()
    {
        return $this->routeRaw;
    }

    private function collectHeaders()
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['CONTENT-TYPE'] = $_SERVER['CONTENT_TYPE'];
        }
        return $headers;
    }

    private function parseBody()
    {
        $contentType = $this->headers['CONTENT-TYPE'] ?? '';
        if (in_array($this->method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            if (strpos($contentType, 'application/json') !== false) {
                $raw = file_get_contents('php://input');
                $decoded = json_decode($raw, true);
                return is_array($decoded) ? $decoded : [];
            }
            if (strpos($contentType, 'multipart/form-data') !== false) {
                return $_POST;
            }
            if ($this->method === 'POST') {
                return $_POST;
            }
            $raw = file_get_contents('php://input');
            parse_str($raw, $result);
            return $result;
        }
        return [];
    }

    public function method()
    {
        return $this->method;
    }

    public function setRouteParams(array $params)
    {
        $this->params = $params;
    }

    public function param($name, $default = null)
    {
        return $this->params[$name] ?? $default;
    }

    public function query($name = null, $default = null)
    {
        if ($name === null) {
            return $this->query;
        }
        return $this->query[$name] ?? $default;
    }

    public function input($name = null, $default = null)
    {
        if ($name === null) {
            return $this->body;
        }
        return $this->body[$name] ?? $default;
    }

    public function all()
    {
        return array_merge($this->query, $this->body, $this->params);
    }

    public function file($name)
    {
        return $this->files[$name] ?? null;
    }

    public function hasFile($name)
    {
        return isset($this->files[$name]) && $this->files[$name]['error'] !== UPLOAD_ERR_NO_FILE;
    }

    public function header($name, $default = null)
    {
        return $this->headers[strtoupper($name)] ?? $default;
    }

    public function bearerToken()
    {
        $auth = $this->header('AUTHORIZATION', '');
        if (stripos($auth, 'Bearer ') === 0) {
            return substr($auth, 7);
        }
        return null;
    }

    public function ip()
    {
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                $parts = explode(',', $_SERVER[$key]);
                return trim($parts[0]);
            }
        }
        return '0.0.0.0';
    }

    public function userAgent()
    {
        return substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
    }
}
