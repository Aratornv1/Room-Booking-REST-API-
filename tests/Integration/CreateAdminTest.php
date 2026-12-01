<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * Runs "artisan admin:create" as a real process on the test database.
 */
final class CreateAdminTest extends DatabaseTestCase
{
    private const string PASSWORD = ' correct horse battery ';

    public function testCreatesAnAdminWithThePasswordFromStandardInput(): void
    {
        [$exitCode, $output] = self::runScript(['Admin@Example.com', 'Admin'], self::PASSWORD . "\n");

        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('Created the admin admin@example.com.', $output);
        self::assertStringNotContainsString(trim(self::PASSWORD), $output);

        $statement = $this->pdo->query('SELECT email, name, role, password_hash FROM users');
        self::assertNotFalse($statement);
        $user = $statement->fetch();
        self::assertIsArray($user);
        self::assertSame(['admin@example.com', 'Admin', 'admin'], [$user['email'], $user['name'], $user['role']]);
        self::assertIsString($user['password_hash']);
        // The spaces are a part of the password.
        self::assertTrue(password_verify(self::PASSWORD, $user['password_hash']));
    }

    public function testAnExistingAccountKeepsItsRole(): void
    {
        $this->pdo->exec("INSERT INTO users (name, email, password_hash) VALUES ('A', 'a@example.com', 'x')");

        [$exitCode, $output] = self::runScript(['a@example.com', 'A'], self::PASSWORD . "\n");

        self::assertSame(1, $exitCode, $output);
        self::assertStringContainsString('already registered', $output);
        self::assertSame(1, $this->rowCount("users WHERE role = 'user'"));
        self::assertSame(1, $this->rowCount('users'));
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputCreatesNothing(array $arguments, string $input, int $expectedCode): void
    {
        [$exitCode, $output] = self::runScript($arguments, $input);

        self::assertSame($expectedCode, $exitCode, $output);
        self::assertSame(0, $this->rowCount('users'));
    }

    /**
     * @return iterable<string, array{list<string>, string, int}>
     */
    public static function invalidInput(): iterable
    {
        yield 'short password' => [['a@example.com', 'A'], "short\n", 1];
        yield 'no password' => [['a@example.com', 'A'], '', 1];
        yield 'invalid email' => [['nobody', 'A'], "correct horse battery\n", 1];
        yield 'missing name' => [['a@example.com'], "correct horse battery\n", 2];
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string} The exit code and both outputs
     */
    private static function runScript(array $arguments, string $input): array
    {
        $process = proc_open(
            [PHP_BINARY, (string) realpath(self::ROOT . '/artisan'), 'admin:create', ...$arguments],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            // Real variables take precedence over .env, so the command uses the test database.
            self::testEnv(),
        );

        if ($process === false) {
            throw new RuntimeException('Cannot start the script.');
        }

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output];
    }
}
