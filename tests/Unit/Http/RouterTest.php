<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Http;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;
use Roombook\Http\Response;
use Roombook\Http\Router;

final class RouterTest extends TestCase
{
    public function testPassesRouteParametersToTheHandler(): void
    {
        $router = new Router();
        $router->add(
            'GET',
            '/api/rooms/{id}/availability',
            static fn (Request $request): Response => new Response(200, (string) $request->routeParameter('id')),
        );

        $response = $router->dispatch(new Request('GET', '/api/rooms/42/availability'));

        self::assertSame('42', $response->body);
    }

    #[DataProvider('unknownPaths')]
    public function testUnknownPathGivesNotFound(string $path): void
    {
        $router = new Router();
        $router->add('GET', '/api/rooms/{id}', static fn (Request $request): Response => new Response());

        try {
            $router->dispatch(new Request('GET', $path));
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->status);
            self::assertSame('route_not_found', $exception->errorCode);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownPaths(): iterable
    {
        yield 'other path' => ['/api/unknown'];
        yield 'zero ID' => ['/api/rooms/0'];
        yield 'text ID' => ['/api/rooms/abc'];
        yield 'too long ID' => ['/api/rooms/1234567890123456789'];
        yield 'trailing slash' => ['/api/rooms/1/'];
        yield 'trailing newline' => ["/api/rooms/1\n"];
    }

    public function testWrongMethodListsAllowedMethods(): void
    {
        $router = new Router();
        $handler = static fn (Request $request): Response => new Response();
        $router->add('GET', '/api/rooms', $handler);
        $router->add('POST', '/api/rooms', $handler);

        try {
            $router->dispatch(new Request('DELETE', '/api/rooms'));
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(405, $exception->status);
            self::assertSame(['Allow' => 'GET, POST'], $exception->headers);
        }
    }

    public function testMiddlewareRunsInOrderAroundTheHandler(): void
    {
        $calls = [];
        /** @return Closure(Request, Closure(Request): Response): Response */
        $middleware = static function (string $name) use (&$calls): Closure {
            return static function (Request $request, Closure $next) use ($name, &$calls): Response {
                $calls[] = $name . ' before';
                $response = $next($request);
                self::assertInstanceOf(Response::class, $response);
                $calls[] = $name . ' after';

                return $response;
            };
        };

        $router = new Router();
        $router->add('GET', '/', static function (Request $request) use (&$calls): Response {
            $calls[] = 'handler';

            return new Response();
        }, [$middleware('first'), $middleware('second')]);

        $router->dispatch(new Request('GET', '/'));

        self::assertSame(['first before', 'second before', 'handler', 'second after', 'first after'], $calls);
    }

    public function testMiddlewareCanStopTheRequest(): void
    {
        $router = new Router();
        $router->add(
            'GET',
            '/',
            static fn (Request $request): Response => self::fail('The handler must not run.'),
            [static fn (Request $request, Closure $next): Response => new Response(401)],
        );

        self::assertSame(401, $router->dispatch(new Request('GET', '/'))->status);
    }
}
