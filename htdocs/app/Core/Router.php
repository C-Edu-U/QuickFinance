<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Maps METHOD + path to a handler. Paths may contain {name} segments,
 * passed to the handler as string arguments after the Request.
 *
 *   $router->get('/accounts/{id}', [AccountController::class, 'show']);
 *
 * Every non-GET request must carry a valid CSRF token; that check lives
 * here so no controller can forget it.
 */
final class Router
{
    /** @var list<array{method: string, regex: string, handler: callable|array}> */
    private array $routes = [];

    public function get(string $path, callable|array $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function add(string $method, string $path, callable|array $handler): void
    {
        $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', rtrim($path, '/') ?: '/');
        $this->routes[] = [
            'method'  => $method,
            'regex'   => '#^' . $pattern . '$#',
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): void
    {
        $this->resolve($request)->send();
    }

    public function resolve(Request $request): Response
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }
            $pathMatched = true;
            if ($route['method'] !== $method) {
                continue;
            }

            if ($method !== 'GET' && !Csrf::verify($request)) {
                return self::error(419, $request);
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return $this->call($route['handler'], $request, array_values($params));
        }

        return self::error($pathMatched ? 405 : 404, $request);
    }

    /** @param list<string> $params */
    private function call(callable|array $handler, Request $request, array $params): Response
    {
        if (is_array($handler) && is_string($handler[0])) {
            $handler = [new $handler[0](), $handler[1]];
        }
        $result = $handler($request, ...$params);

        if ($result instanceof Response) {
            return $result;
        }
        return Response::html((string) $result);
    }

    public static function error(int $code, ?Request $request = null): Response
    {
        if ($request !== null && $request->wantsJson()) {
            return Response::json(['error' => t('errors.' . $code . '.title')], $code);
        }
        return Response::view('errors/error', ['code' => $code, 'title' => t('errors.' . $code . '.title')], 'bare', $code);
    }
}
