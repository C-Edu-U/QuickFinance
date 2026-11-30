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
 *
 * Middleware are named checks that run before the handler and may answer
 * instead of it (e.g. 'auth' redirects to the login page):
 *
 *   $router->middleware('auth', Authenticate::class);
 *   $router->group(['auth'], function (Router $r) { $r->get(...); });
 */
final class Router
{
    /** @var list<array{method: string, path: string, regex: string, handler: callable|array, middleware: list<string>}> */
    private array $routes = [];

    /** @var array<string, callable|class-string> */
    private array $middleware = [];

    /** @var list<list<string>> */
    private array $groupStack = [];

    /** @param callable|class-string $handler  invokable: fn (Request): ?Response */
    public function middleware(string $name, callable|string $handler): void
    {
        $this->middleware[$name] = $handler;
    }

    /** Every route registered inside $routes gets these middleware. */
    public function group(array $middleware, callable $routes): void
    {
        $this->groupStack[] = $middleware;
        try {
            $routes($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /** Whether a route already answers METHOD + this exact path. */
    public function has(string $method, string $path): bool
    {
        foreach ($this->routes as $route) {
            if ($route['method'] === $method && preg_match($route['regex'], $path)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Every route as registered, for tests that check them all.
     *
     * @return list<array{method: string, path: string, middleware: list<string>}>
     */
    public function routes(): array
    {
        return array_map(static fn (array $r): array => ['method' => $r['method'], 'path' => $r['path'], 'middleware' => $r['middleware']], $this->routes);
    }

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
            'method'     => $method,
            'path'       => $path,
            'regex'      => '#^' . $pattern . '$#',
            'handler'    => $handler,
            'middleware' => array_merge([], ...$this->groupStack),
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
                Log::event('csrf.rejected', ['method' => $method, 'path' => $request->path]);
                return self::error(419, $request);
            }

            foreach ($route['middleware'] as $name) {
                $answer = $this->runMiddleware($name, $request);
                if ($answer !== null) {
                    return $answer;
                }
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
            return $this->call($route['handler'], $request, array_values($params));
        }

        return self::error($pathMatched ? 405 : 404, $request);
    }

    private function runMiddleware(string $name, Request $request): ?Response
    {
        $handler = $this->middleware[$name] ?? null;
        if ($handler === null) {
            throw new \LogicException("Unknown middleware: {$name}");
        }
        if (is_string($handler)) {
            $handler = new $handler();
        }
        return $handler($request);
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

    /**
     * $code picks the message; the HTTP status is the same except for 419
     * (CSRF failure, "session expired"), which is not a registered status:
     * Apache turns it into a 500, so it is sent as 403.
     */
    public static function error(int $code, ?Request $request = null): Response
    {
        $status = $code === 419 ? 403 : $code;
        if ($request !== null && $request->wantsJson()) {
            return Response::json(['error' => t('errors.' . $code . '.title')], $status);
        }
        return Response::view('errors/error', [
            'code'   => $code,
            'status' => $status,
            'title'  => t('errors.' . $code . '.title'),
        ], 'bare', $status);
    }
}
