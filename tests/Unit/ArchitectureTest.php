<?php

declare(strict_types=1);

namespace Roombook\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Keeps the direction of the dependencies between the layers.
 */
final class ArchitectureTest extends TestCase
{
    /**
     * @param list<string> $forbidden Namespaces that the layer must not use
     */
    #[DataProvider('layers')]
    public function testALayerDoesNotUseOuterLayers(string $layer, array $forbidden): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__ . '/../../src/' . $layer, FilesystemIterator::SKIP_DOTS),
        );
        $violations = [];
        $checked = 0;

        foreach ($files as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            $code = (string) file_get_contents($file->getPathname());
            $checked++;

            foreach ($forbidden as $namespace) {
                if (str_contains($code, 'Roombook\\' . $namespace . '\\')) {
                    $violations[] = $file->getFilename() . ' uses ' . $namespace;
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $violations);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function layers(): iterable
    {
        yield 'Domain' => ['Domain', ['Services', 'Http', 'Infrastructure', 'Factory']];
        yield 'Infrastructure' => ['Infrastructure', ['Factory']];
        yield 'Services' => ['Services', ['Http', 'Infrastructure', 'Factory']];
        yield 'Http' => ['Http', ['Infrastructure', 'Factory']];
    }
}
