<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Exceptions\ValidationException;
use App\Http\Requests\ApiRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AuthRequestsTest extends TestCase
{
    private const array VALID = ['name' => 'Alice', 'email' => 'alice@example.com', 'password' => 'long enough'];

    #[DataProvider('validValues')]
    public function testAcceptsBoundaryValues(string $field, string $value): void
    {
        $request = $this->validated(RegisterRequest::class, [$field => $value] + self::VALID);

        self::assertSame($value, $request->input($field));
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
        $errors = $this->errors(RegisterRequest::class, [$field => $value] + self::VALID);

        self::assertSame([$field], array_keys($errors));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidValues(): iterable
    {
        yield 'blank name' => ['name', '   '];
        yield 'empty name' => ['name', ''];
        yield 'name of 101 characters' => ['name', str_repeat('a', 101)];
        yield 'name with a null character' => ['name', "A\0B"];
        yield 'name that is not a string' => ['name', 5];
        yield 'invalid email' => ['email', 'alice'];
        yield 'email as a list' => ['email', ['alice@example.com']];
        yield 'email that is null' => ['email', null];
        yield 'password of 9 characters' => ['password', str_repeat('a', 9)];
        yield 'password of 73 bytes' => ['password', str_repeat('a', 73)];
        yield 'password over 72 bytes in 37 characters' => ['password', str_repeat('Ї', 37)];
        yield 'password with a null character' => ['password', "long enough\0"];
    }

    public function testReportsAllErrorsAtOnce(): void
    {
        $errors = $this->errors(RegisterRequest::class, ['role' => 'admin']);

        $fields = array_keys($errors);
        sort($fields);
        self::assertSame(['email', 'name', 'password', 'role'], $fields);
        self::assertSame('Is required.', $errors['name']);
        self::assertSame('This field is not allowed.', $errors['role']);
    }

    public function testLoginNormalizesTheEmail(): void
    {
        $request = $this->validated(LoginRequest::class, ['email' => ' Alice@Example.COM ', 'password' => 'x']);

        self::assertSame('alice@example.com', $request->toData()->email);
    }

    /**
     * @template T of ApiRequest
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $body
     *
     * @return T
     */
    private function validated(string $class, array $body): ApiRequest
    {
        $request = $class::createFrom(Request::create(
            '/',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode((object) $body, JSON_THROW_ON_ERROR),
        ));
        $request->setContainer($this->app);
        $request->validateResolved();

        return $request;
    }

    /**
     * @param class-string<ApiRequest> $class
     * @param array<string, mixed>     $body
     *
     * @return array<array-key, string>
     */
    private function errors(string $class, array $body): array
    {
        try {
            $this->validated($class, $body);
        } catch (ValidationException $exception) {
            return $exception->details;
        }

        self::fail('An exception was expected.');
    }
}
