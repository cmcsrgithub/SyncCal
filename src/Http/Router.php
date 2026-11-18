<?php

declare(strict_types=1);

namespace SyncCal\Http;

final class Router
{
    /** @var list<array{string,string,callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-z_]+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(Request $request): Response
    {
        $allowed = false;
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (!preg_match($regex, $request->path, $m)) {
                continue;
            }
            $allowed = true;
            if ($method !== $request->method && !($method === 'GET' && $request->method === 'HEAD')) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $result = $handler($request, ...$params);
            return $result instanceof Response ? $result : new Response((string) $result);
        }
        return $allowed
            ? new Response('Method not allowed', 405)
            : new Response(\SyncCal\View::render('public/error', ['title' => 'Not found', 'message' => 'That page does not exist.']), 404);
    }
}
