<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use App\Logging\CreateJsonLinesLogger;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

final class JsonLinesLoggerTest extends TestCase
{
    private string $directory = '';

    private string|false $phpErrorLog = false;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/roombook-log-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if ($this->phpErrorLog !== false) {
            ini_set('error_log', $this->phpErrorLog);
        }

        @unlink($this->directory . '/app.log');
        @unlink($this->directory . '/error.log');
        @unlink($this->directory . '-php.log');
        @unlink($this->directory);
        @rmdir($this->directory);
    }

    public function testWritesJsonLines(): void
    {
        $logger = $this->logger();
        $logger->info('First', ['request_id' => 'abc']);
        $logger->error("Second\nline");

        $lines = self::lines($this->directory . '/app.log');
        self::assertCount(2, $lines);
        $first = json_decode($lines[0], true);
        self::assertIsArray($first);
        self::assertSame(['info', 'First', 'abc'], [$first['level'], $first['message'], $first['request_id']]);
        self::assertIsString($first['time']);
    }

    public function testOnlyErrorsReachTheErrorFile(): void
    {
        $this->redirectThePhpErrorLog();
        $logger = $this->logger();
        $logger->info('Access');
        $logger->warning('Warning');
        $logger->error('Failure');

        $lines = self::lines($this->directory . '/error.log');
        self::assertCount(1, $lines);
        self::assertStringContainsString('"message":"Failure"', $lines[0]);
        // The files work, so nothing goes to the fallback.
        self::assertFileDoesNotExist($this->directory . '-php.log');
    }

    public function testOthersGetNoAccessToTheFiles(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('Windows does not use these permissions.');
        }

        $this->logger()->error('Failure');

        // The umask can only remove permissions, so others never get access.
        self::assertSame(0, fileperms($this->directory) & 0027);
        self::assertSame(0, fileperms($this->directory . '/app.log') & 0137);
        self::assertSame(0, fileperms($this->directory . '/error.log') & 0137);
    }

    public function testAFileThatCannotBeWrittenFallsBackToThePhpLog(): void
    {
        // A file takes the place of the log directory.
        file_put_contents($this->directory, '');
        $this->redirectThePhpErrorLog();

        $this->logger()->error('Kept message');

        self::assertStringContainsString('Kept message', (string) file_get_contents($this->directory . '-php.log'));
    }

    /**
     * The fallback writes to the PHP error log. PHPUnit sets its own one before each test,
     * so the test changes it after that.
     */
    private function redirectThePhpErrorLog(): void
    {
        $this->phpErrorLog = ini_set('error_log', $this->directory . '-php.log');
    }

    private function logger(): Logger
    {
        return (new CreateJsonLinesLogger())([
            'path' => $this->directory . '/app.log',
            'error_path' => $this->directory . '/error.log',
        ]);
    }

    /**
     * @return list<string>
     */
    private static function lines(string $path): array
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return $lines;
    }
}
