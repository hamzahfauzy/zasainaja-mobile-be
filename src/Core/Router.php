<?php

namespace App\Core;

final class Router
{
    private array $routes = [];
    public function add(string $method, string $pattern, callable $handler, bool $auth = true): void
    {
        $this->routes[] = [$method, $pattern, $handler, $auth];
    }
    public function dispatch(): void
    {
        $method = Request::method();
        $path = Request::path();
        foreach ($this->routes as [$m, $pattern, $handler, $auth]) {
            $names = [];
            $regex = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', function ($x) use (&$names) {
                $names[] = $x[1];
                return '([0-9]+)';
            }, $pattern);
            if ($m !== $method || !preg_match('#^' . $regex . '$#', $path, $matches)) continue;
            array_shift($matches);
            $params = [];
            foreach ($names as $i => $n) $params[$n] = (int)$matches[$i];
            $user = $auth ? Auth::user() : null;
            $handler($params, $user);
            return;
        }
        Response::error('Endpoint tidak ditemukan.', 404);
    }
}
