<?php

declare(strict_types=1);

namespace Roombook\Http;

use Closure;
use InvalidArgumentException;
use Roombook\Http\Exception\HttpException;

/**
 * Handlers have the signature `Closure(Request): Response`.
 * Middleware has the signature `Closure(Request, Closure(Request): Response): Response`
 * and runs in the order in which it is listed.
 */
final class Router
{
    /**
     * @var list<array{
     *     method: string,
     *     regex: string,
     *     handler: Closure(Request): Response,
     *     middleware: list<Closure(Request, Closure(Request): Response): Response>
     * }>
     */
    private array $routes = [];

    /**
     * A placeholder such as {id} matches a positive integer.
     *
     * @param Closure(Request): Response                                   $handler
     * @param list<Closure(Request, Closure(Request): Response): Response> $middleware
     */
    public function add(string $method, string $path, Closure $handler, array $middleware = []): void
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if (preg_match('/^\{([a-z][a-zA-Z0-9_]*)\}$/', $segment, $matches) === 1) {
                // At most 18 digits, so the value always fits into a 64-bit integer.
                $segments[] = '(?<' . $matches[1] . '>[1-9][0-9]{0,17})';
            } elseif (str_contains($segment, '{') || str_contains($segment, '}')) {
                throw new InvalidArgumentException('Invalid route path: ' . $path);
            } else {
                $segments[] = preg_quote($segment, '#');
            }
        }

        $this->routes[] = [
            'method' => strtoupper($method),
            'regex' => '#^' . implode('/', $segments) . '$#D',
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    /**
     * @throws HttpException
     */
    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $request->path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== $request->method) {
                $allowedMethods[$route['method']] = true;
                continue;
            }

            $parameters = array_filter($matches, is_string(...), ARRAY_FILTER_USE_KEY);
            $next = $route['handler'];

            foreach (array_reverse($route['middleware']) as $middleware) {
                $next = static fn (Request $request): Response => $middleware($request, $next);
            }

            return $next($request->withRouteParameters($parameters));
        }

        if ($allowedMethods !== []) {
            throw new HttpException(
                405,
                'method_not_allowed',
                'The method is not allowed for this route.',
                headers: ['Allow' => implode(', ', array_keys($allowedMethods))],
            );
        }

        throw new HttpException(404, 'route_not_found', 'The route was not found.');
    }
}
