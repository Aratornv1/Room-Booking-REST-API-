<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Keeps the direction of the dependencies between the layers. The business rules do not
 * depend on the framework.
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
            new RecursiveDirectoryIterator(__DIR__ . '/../../app/' . $layer, FilesystemIterator::SKIP_DOTS),
        );
        $violations = [];
        $checked = 0;

        foreach ($files as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            $code = (string) file_get_contents($file->getPathname());
            $checked++;

            foreach ($forbidden as $namespace) {
                if (str_contains($code, $namespace . chr(92))) {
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
        yield 'Domain' => ['Domain', [
            'App\Services',
            'App\Http',
            'App\Repositories',
            'App\Models',
            'App\Payment',
            'App\Exceptions',
            'App\Support',
            'App\Console',
            'App\Providers',
            'App\Rules',
            'App\Logging',
            'Illuminate',
        ]];
        yield 'Services' => ['Services', [
            'App\Http',
            'App\Repositories',
            'App\Models',
            'App\Payment',
            'App\Exceptions',
            'App\Support',
            'App\Console',
            'App\Providers',
            'App\Rules',
            'App\Logging',
            'Illuminate',
        ]];
        yield 'Repositories' => ['Repositories', [
            'App\Http',
            'App\Payment',
            'App\Console',
            'App\Providers',
            'App\Rules',
        ]];
        yield 'Models' => ['Models', [
            'App\Services',
            'App\Http',
            'App\Payment',
            'App\Console',
            'App\Providers',
            'App\Rules',
            'App\Logging',
        ]];
        yield 'Http' => ['Http', [
            'App\Repositories',
            'App\Models',
            'App\Payment',
            'App\Console',
            'App\Providers',
        ]];
    }
}
