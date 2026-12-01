<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * Checks the answers that do not need a database.
 */
final class ApplicationTest extends TestCase
{
    #[DataProvider('unknownPaths')]
    public function testAnUnknownPathUsesTheCommonErrorFormat(string $path): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $this->app->instance(LoggerInterface::class, $logger);

        $response = $this->get($path);

        $response->assertStatus(404);
        self::assertSame(
            '{"error":{"code":"route_not_found","message":"The route was not found.","details":{}}}',
            $response->getContent(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownPaths(): iterable
    {
        yield 'other path' => ['/api/unknown'];
        yield 'zero ID' => ['/api/rooms/0/availability'];
        yield 'text ID' => ['/api/rooms/abc/availability'];
        yield 'too long ID' => ['/api/rooms/1234567890123456789/availability'];
        yield 'newline after an ID' => ['/api/bookings/1%0A'];
        yield 'the file route of the framework' => ['/storage/file.txt'];
    }

    public function testAWrongMethodListsTheAllowedMethods(): void
    {
        $response = $this->delete('/api/rooms');

        $response->assertStatus(405);
        $response->assertJsonPath('error.code', 'method_not_allowed');
        $allowed = array_map(trim(...), explode(',', (string) $response->headers->get('Allow')));
        sort($allowed);
        self::assertSame(['GET', 'HEAD', 'POST'], $allowed);
    }

    public function testAnUnexpectedErrorIsHiddenAndLoggedWithTheRequestId(): void
    {
        Route::get('/failure', static fn (): never => throw new RuntimeException('secret'));
        $context = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->willReturnCallback(
            static function (string $message, array $given) use (&$context): void {
                $context = $given;
            },
        );
        $this->app->instance(LoggerInterface::class, $logger);

        $response = $this->get('/failure');

        $response->assertStatus(500);
        $response->assertJsonPath('error.code', 'internal_error');
        self::assertStringNotContainsString('secret', (string) $response->getContent());
        self::assertSame($response->headers->get('X-Request-ID'), $context['request_id'] ?? null);
    }

    public function testEveryResponseGetsAUniqueRequestIdAndSecurityHeaders(): void
    {
        $first = $this->get('/missing');
        $second = $this->get('/missing');

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', (string) $first->headers->get('X-Request-ID'));
        self::assertNotSame($first->headers->get('X-Request-ID'), $second->headers->get('X-Request-ID'));
        $first->assertHeader('X-Content-Type-Options', 'nosniff');
        $first->assertHeader('Content-Security-Policy', "default-src 'self'");
        $first->assertHeader('Cache-Control', 'no-store, private');
    }
}
