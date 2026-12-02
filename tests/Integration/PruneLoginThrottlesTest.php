<?php

declare(strict_types=1);

namespace Tests\Integration;

use RuntimeException;

/**
 * Runs "artisan login-throttles:prune" as a real process on the test database.
 */
final class PruneLoginThrottlesTest extends DatabaseTestCase
{
    public function testDeletesOnlyTheCountersWhoseWindowHasEnded(): void
    {
        $this->pdo->exec(
            "INSERT INTO login_throttles (key_hash, attempts, window_started_at) VALUES
                (repeat('a', 64), 5, now() - INTERVAL '1 day'),
                (repeat('b', 64), 5, now() - INTERVAL '16 minutes'),
                (repeat('c', 64), 5, now() - INTERVAL '14 minutes')",
        );

        [$exitCode, $output] = self::runScript();

        self::assertSame(0, $exitCode, $output);
        self::assertStringContainsString('Deleted login counters: 2', $output);
        self::assertSame(1, $this->rowCount('login_throttles'));
        self::assertSame(1, $this->rowCount("login_throttles WHERE key_hash = repeat('c', 64)"));
    }

    /**
     * @return array{int, string} The exit code and both outputs
     */
    private static function runScript(): array
    {
        // A relative path starts at the project root. Log files are not committed.
        $log = 'storage/logs/prune-test-' . bin2hex(random_bytes(6)) . '.log';
        $process = proc_open(
            [PHP_BINARY, (string) realpath(self::ROOT . '/artisan'), 'login-throttles:prune'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            // Real variables take precedence over .env, so the command uses the test database.
            array_merge(self::testEnv(), ['LOG_PATH' => $log]),
        );

        if ($process === false) {
            throw new RuntimeException('Cannot start the script.');
        }

        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        self::assertFileExists(self::ROOT . '/' . $log);
        @unlink(self::ROOT . '/' . $log);

        return [$exitCode, $output];
    }
}
