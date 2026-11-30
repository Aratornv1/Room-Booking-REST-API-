<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Request;

final class RequestTest extends TestCase
{
    public function testReadsAJsonObject(): void
    {
        $request = self::jsonRequest('{"capacity": 4}', 'Application/JSON; charset=utf-8');

        self::assertSame(['capacity' => 4], $request->json());
    }

    public function testAcceptsAnEmptyObject(): void
    {
        self::assertSame([], self::jsonRequest('{}')->json());
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsABodyThatIsNotAJsonObject(string $body): void
    {
        $this->assertJsonError(self::jsonRequest($body), 400, 'invalid_json');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'empty' => [''];
        yield 'broken' => ['{"a":'];
        yield 'empty list' => ['[]'];
        yield 'list' => ['[1]'];
        yield 'string' => ['"text"'];
        yield 'null' => ['null'];
    }

    public function testRejectsAWrongContentType(): void
    {
        $this->assertJsonError(self::jsonRequest('{}', 'text/plain'), 415, 'unsupported_media_type');
    }

    public function testRejectsAMissingContentType(): void
    {
        $this->assertJsonError(new Request('POST', '/', body: '{}'), 415, 'unsupported_media_type');
    }

    public function testAcceptsABodyAtTheSizeLimit(): void
    {
        $body = str_pad('{}', Request::MAX_BODY_BYTES);

        self::assertSame([], self::jsonRequest($body)->json());
    }

    public function testRejectsABodyOverTheSizeLimit(): void
    {
        $body = str_pad('{}', Request::MAX_BODY_BYTES + 1);

        $this->assertJsonError(self::jsonRequest($body), 413, 'payload_too_large');
    }

    public function testHeaderNamesAreNotCaseSensitive(): void
    {
        $request = new Request('get', '/', headers: ['X-CSRF-TOKEN' => 'abc']);

        self::assertSame('abc', $request->header('x-csrf-token'));
        self::assertSame('GET', $request->method);
    }

    private static function jsonRequest(string $body, string $contentType = 'application/json'): Request
    {
        return new Request('POST', '/', headers: ['Content-Type' => $contentType], body: $body);
    }

    private function assertJsonError(Request $request, int $status, string $code): void
    {
        try {
            $request->json();
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->status);
            self::assertSame($code, $exception->errorCode);
        }
    }
}
