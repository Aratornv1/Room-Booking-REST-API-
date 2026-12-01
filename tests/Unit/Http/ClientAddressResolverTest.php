<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Http;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Http\ClientAddressResolver;
use Roombook\Http\Request;

final class ClientAddressResolverTest extends TestCase
{
    private const string PROXIES = '10.0.0.1, 10.0.0.2, 2001:db8::1';

    #[DataProvider('requests')]
    public function testFindsTheAddressOfTheClient(string $remote, ?string $forwarded, string $expected): void
    {
        $headers = $forwarded === null ? [] : ['X-Forwarded-For' => $forwarded];
        $request = new Request('GET', '/', headers: $headers, remoteAddress: $remote);

        self::assertSame($expected, ClientAddressResolver::fromList(self::PROXIES)->resolve($request));
    }

    /**
     * @return iterable<string, array{string, string|null, string}>
     */
    public static function requests(): iterable
    {
        yield 'the header of an unknown sender is ignored' => ['203.0.113.5', '198.51.100.7', '203.0.113.5'];
        yield 'a trusted proxy' => ['10.0.0.1', '198.51.100.7', '198.51.100.7'];
        yield 'a client adds a false address' => ['10.0.0.1', '192.0.2.1, 198.51.100.7', '198.51.100.7'];
        yield 'two trusted proxies' => ['10.0.0.1', '198.51.100.7, 10.0.0.2', '198.51.100.7'];
        yield 'no header' => ['10.0.0.1', null, '10.0.0.1'];
        yield 'empty header' => ['10.0.0.1', '', '10.0.0.1'];
        yield 'not an address' => ['10.0.0.1', '198.51.100.7, unknown', '10.0.0.1'];
        yield 'another form of an IPv6 proxy' => ['2001:0db8:0:0:0:0:0:1', '2001:db8::9', '2001:db8::9'];
    }

    public function testNoProxyIsTrustedByDefault(): void
    {
        $request = new Request('GET', '/', headers: ['X-Forwarded-For' => '198.51.100.7'], remoteAddress: '10.0.0.1');

        self::assertSame('10.0.0.1', ClientAddressResolver::fromList('')->resolve($request));
    }

    public function testRejectsAProxyThatIsNotAnAddress(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ClientAddressResolver::fromList('10.0.0.0/8');
    }
}
