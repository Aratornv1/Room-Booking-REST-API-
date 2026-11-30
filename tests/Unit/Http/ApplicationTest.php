<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Http;

use PHPUnit\Framework\TestCase;
use Roombook\Http\Application;
use Roombook\Http\ErrorHandler;
use Roombook\Http\Request;
use Roombook\Http\RequestContext;
use Roombook\Http\Response;
use Roombook\Http\Router;
use Roombook\Infrastructure\Logging\LoggerInterface;
use RuntimeException;

final class ApplicationTest extends TestCase
{
    public function testHttpErrorUsesTheCommonFormat(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        $response = (new Application(new Router(), new ErrorHandler($logger), $logger, new RequestContext()))
            ->handle(new Request('GET', '/missing'));

        self::assertSame(404, $response->status);
        self::assertSame(
            '{"error":{"code":"route_not_found","message":"The route was not found.","details":{}}}',
            $response->body,
        );
        self::assertSame('application/json; charset=utf-8', $response->headers['Content-Type']);
    }

    public function testUnexpectedErrorIsHiddenAndLoggedWithTheRequestId(): void
    {
        $router = new Router();
        $router->add('GET', '/', static fn (Request $request): Response => throw new RuntimeException('secret'));

        $context = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->willReturnCallback(
            static function (string $message, array $given) use (&$context): void {
                $context = $given;
            },
        );

        $application = new Application($router, new ErrorHandler($logger), $logger, new RequestContext());
        $response = $application->handle(new Request('GET', '/'));

        self::assertSame(500, $response->status);
        self::assertStringContainsString('"code":"internal_error"', $response->body);
        self::assertStringNotContainsString('secret', $response->body);
        self::assertSame($response->headers['X-Request-ID'], $context['request_id'] ?? null);
    }

    public function testEveryResponseGetsAUniqueRequestIdAndSecurityHeaders(): void
    {
        $logger = self::createStub(LoggerInterface::class);
        $application = new Application(new Router(), new ErrorHandler($logger), $logger, new RequestContext());
        $first = $application->handle(new Request('GET', '/'));
        $second = $application->handle(new Request('GET', '/'));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $first->headers['X-Request-ID']);
        self::assertNotSame($first->headers['X-Request-ID'], $second->headers['X-Request-ID']);
        self::assertSame('nosniff', $first->headers['X-Content-Type-Options']);
        self::assertSame('no-store', $first->headers['Cache-Control']);
    }
}
