<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Roombook\Http\Exception\HttpException;
use Roombook\Http\Input\AuthInput;

final class AuthInputTest extends TestCase
{
    private const array VALID = ['name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'long enough'];

    #[DataProvider('validValues')]
    public function testAcceptsBoundaryValues(string $field, string $value): void
    {
        AuthInput::register([$field => $value] + self::VALID);

        $this->expectNotToPerformAssertions();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validValues(): iterable
    {
        yield 'name of 1 character' => ['name', 'A'];
        yield 'name of 100 characters' => ['name', str_repeat('Ї', 100)];
        yield 'password of 10 characters' => ['password', str_repeat('a', 10)];
        yield 'password of 72 bytes' => ['password', str_repeat('a', 72)];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValues(string $field, mixed $value): void
    {
        try {
            AuthInput::register([$field => $value] + self::VALID);
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->status);
            self::assertSame([$field], array_keys($exception->details));
        }
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield 'blank name' => ['name', '   '];
        yield 'name of 101 characters' => ['name', str_repeat('a', 101)];
        yield 'name with a null character' => ['name', "A\0B"];
        yield 'name that is not a string' => ['name', 5];
        yield 'invalid email' => ['email', 'alice'];
        yield 'email as a list' => ['email', ['alice@example.com']];
        yield 'password of 9 characters' => ['password', str_repeat('a', 9)];
        yield 'password of 73 bytes' => ['password', str_repeat('a', 73)];
        yield 'password over 72 bytes in 37 characters' => ['password', str_repeat('Ї', 37)];
        yield 'password with a null character' => ['password', "long enough\0"];
    }

    public function testReportsAllErrorsAtOnce(): void
    {
        try {
            AuthInput::register(['role' => 'admin']);
            self::fail('An exception was expected.');
        } catch (HttpException $exception) {
            self::assertSame(['role', 'name', 'email', 'password'], array_keys($exception->details));
        }
    }

    public function testLoginNormalizesTheEmail(): void
    {
        $data = AuthInput::login(['email' => ' Alice@Example.COM ', 'password' => 'x']);

        self::assertSame('alice@example.com', $data->email);
    }
}
