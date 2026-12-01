<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Exceptions\ApiException;
use App\Http\JsonBody;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonBodyTest extends TestCase
{
    public function testReadsAJsonObject(): void
    {
        $request = self::request('{"capacity": 4}', 'Application/JSON; charset=utf-8');

        self::assertSame(['capacity' => 4], JsonBody::read($request));
    }

    public function testAcceptsAnEmptyObject(): void
    {
        self::assertSame([], JsonBody::read(self::request('{}')));
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsABodyThatIsNotAJsonObject(string $body): void
    {
        self::assertError(self::request($body), 400, 'invalid_json');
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
        self::assertError(self::request('{}', 'text/plain'), 415, 'unsupported_media_type');
    }

    public function testRejectsAMissingContentType(): void
    {
        $request = self::request('{}');
        $request->headers->remove('Content-Type');

        self::assertError($request, 415, 'unsupported_media_type');
    }

    public function testAcceptsABodyAtTheSizeLimit(): void
    {
        self::assertSame([], JsonBody::read(self::request(str_pad('{}', JsonBody::MAX_BYTES))));
    }

    public function testRejectsABodyOverTheSizeLimit(): void
    {
        self::assertError(self::request(str_pad('{}', JsonBody::MAX_BYTES + 1)), 413, 'payload_too_large');
    }

    private static function request(string $body, string $contentType = 'application/json'): Request
    {
        return Request::create('/', 'POST', server: ['CONTENT_TYPE' => $contentType], content: $body);
    }

    private static function assertError(Request $request, int $status, string $code): void
    {
        try {
            JsonBody::read($request);
            self::fail('An exception was expected.');
        } catch (ApiException $exception) {
            self::assertSame($status, $exception->status);
            self::assertSame($code, $exception->errorCode);
        }
    }
}
