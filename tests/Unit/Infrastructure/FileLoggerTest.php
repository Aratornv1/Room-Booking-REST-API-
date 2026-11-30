<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit\Infrastructure;

use PHPUnit\Framework\TestCase;
use Roombook\Infrastructure\Logging\FileLogger;

final class FileLoggerTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/roombook-log-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/app.log');
        @rmdir($this->directory);
    }

    public function testWritesJsonLinesWithRestrictedPermissions(): void
    {
        $logger = new FileLogger($this->directory . '/app.log');
        $logger->info('First', ['request_id' => 'abc']);
        $logger->error("Second\nline");

        $lines = file($this->directory . '/app.log', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(2, $lines);
        $first = json_decode($lines[0], true);
        self::assertIsArray($first);
        self::assertSame(['info', 'First', 'abc'], [$first['level'], $first['message'], $first['request_id']]);
        // The umask can only remove permissions, so others never get access.
        self::assertSame(0, fileperms($this->directory) & 0027);
        self::assertSame(0, fileperms($this->directory . '/app.log') & 0137);
    }

    public function testARelativePathStartsAtTheProjectRoot(): void
    {
        FileLogger::fromEnv(['LOG_PATH' => 'app.log'], $this->createDirectory())->info('Message');

        self::assertFileExists($this->directory . '/app.log');
    }

    private function createDirectory(): string
    {
        mkdir($this->directory, 0750);

        return $this->directory;
    }
}
