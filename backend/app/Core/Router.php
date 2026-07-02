<?php

namespace App\Core;

/**
 * روتر سبک مبتنی بر Regex برای مسیرهای API و سایت عمومی.
 * از پارامتر __route (که در .htaccess ست می‌شود) به جای PATH_INFO استفاده می‌کند
 * تا با پیکربندی‌های مختلف هاست (آپاچی/لایت‌اسپید، mod_php/php-fpm) سازگار باشد.
 */
class Router
{
    private $routes = [];
    private $groupMiddleware = [];
    private $groupPrefix = '';

    public function group(array $options, callable $callback)
    {
        $previousMiddleware = $this->groupMiddleware;
        $previousPrefix = $this->groupPrefix;

        $this->groupMiddleware = array_merge($previousMiddleware, $options['middleware'] ?? []);
        $this->groupPrefix = $previousPrefix . ($options['prefix'] ?? '');

        $callback($this);

        $this->groupMiddleware = $previousMiddleware;
        $this->groupPrefix = $previousPrefix;
    }

    private function addRoute($method, $path, $handler, array $middleware = [])
    {
        $fullPath = rtrim($this->groupPrefix . $path, '/');
        if ($fullPath === '') {
            $fullPath = '/';
        }
        $this->routes[] = [
            'method' => $method,
            'path' => $fullPath,
            'handler' => $handler,
            'middleware' => array_merge($this->groupMiddleware, $middleware),
        ];
    }

    public function get($path, $handler, array $middleware = [])
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post($path, $handler, array $middleware = [])
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    public function put($path, $handler, array $middleware = [])
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }

    public function patch($path, $handler, array $middleware = [])
    {
        $this->addRoute('PATCH', $path, $handler, $middleware);
    }

    public function delete($path, $handler, array $middleware = [])
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    private function toRegex($path)
    {
        $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $path);
        return '#^' . $pattern . '$#u';
    }

    public function dispatch(Request $request)
    {
        $method = $request->method();
        if ($method === 'HEAD') {
            $method = 'GET';
        }
        $path = '/' . trim($request->routePath(), '/');
        if ($path === '/') {
            $path = '/';
        } else {
            $path = rtrim($path, '/');
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }
            $regex = $this->toRegex($route['path']);
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, function ($key) {
                    return !is_int($key);
                }, ARRAY_FILTER_USE_KEY);
                $request->setRouteParams($params);

                return $this->runPipeline($route['middleware'], $route['handler'], $request);
            }
        }

        Response::error('مسیر یافت نشد.', 404);
    }

    private function runPipeline(array $middleware, $handler, Request $request)
    {
        $next = function ($request) use ($handler) {
            return $this->callHandler($handler, $request);
        };

        foreach (array_reverse($middleware) as $middlewareEntry) {
            $next = function ($request) use ($middlewareEntry, $next) {
                if ($middlewareEntry instanceof \Closure) {
                    return $middlewareEntry($request, $next);
                }
                /** @var Middleware $instance */
                $instance = new $middlewareEntry();
                return $instance->handle($request, $next);
            };
        }

        return $next($request);
    }

    private function callHandler($handler, Request $request)
    {
        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;
            $controller = new $class();
            return $controller->$method($request);
        }
        if (is_callable($handler)) {
            return $handler($request);
        }
        throw new \RuntimeException('Invalid route handler.');
    }
}
