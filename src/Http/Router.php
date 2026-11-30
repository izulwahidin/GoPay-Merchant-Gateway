<?php

declare(strict_types=1);

namespace GopayGateway\Http;

/** Small regex router. Handlers are callables receiving (Request, params). */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable}> */
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    public function any(string $pattern, callable $handler): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->add($method, $pattern, $handler);
        }
    }

    public function add(string $method, string $pattern, callable $handler): void
    {
        $segments = array_map(
            static fn (string $segment): string => str_starts_with($segment, '{')
                ? '(?P<' . substr($segment, 1, -1) . '>[^/]+)'
                : preg_quote($segment, '/'),
            explode('/', trim($pattern, '/'))
        );
        $regex = '#^/' . implode('/', $segments) . '$#';

        $this->routes[] = ['method' => strtoupper($method), 'regex' => $regex, 'handler' => $handler];
    }

    public function dispatch(Request $request): Response
    {
        foreach ($this->routes as $route) {
            if ($route['method'] !== $request->method()) {
                continue;
            }
            if (preg_match($route['regex'], $request->path(), $matches) !== 1) {
                continue;
            }

            $params = [];
            foreach ($matches as $key => $value) {
                if (!is_int($key)) {
                    $params[$key] = rawurldecode($value);
                }
            }

            return ($route['handler'])($request, $params);
        }

        throw HttpException::notFound('Endpoint tidak ditemukan');
    }
}
