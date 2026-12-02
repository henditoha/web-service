<?php

declare(strict_types=1);

final class Router
{
    /** @var array<string, callable|array{0:string,1:string}> */
    private array $routes = [];

    public function get(string $path, callable|array $handler): void
    {
        $this->routes['GET ' . $this->normalize($path)] = $handler;
    }

    public function post(string $path, callable|array $handler): void
    {
        $this->routes['POST ' . $this->normalize($path)] = $handler;
    }

    public function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = $_GET['__route'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if (!is_string($path)) {
            http_response_code(400);
            echo 'Permintaan tidak valid.';
            return;
        }

        if (isset($_GET['__path_info']) && is_string($_GET['__path_info'])) {
            $_SERVER['PATH_INFO'] = $_GET['__path_info'];
        }

        $key = $method . ' ' . $this->normalize($path);

        if (!isset($this->routes[$key])) {
            http_response_code(404);
            echo 'Halaman tidak ditemukan.';
            return;
        }

        $handler = $this->routes[$key];
        if (is_array($handler)) {
            [$class, $methodName] = $handler;
            (new $class())->{$methodName}();
            return;
        }

        $handler();
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');
        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
