<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Tests\Domain;

use FilesystemIterator;
use Middag\Demo\Helpdesk\Tests\Architecture\ShellTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The domain namespace is `Middag\Demo\Helpdesk\`; the PSR-4 maps of the root
 * and shell manifests are the ones DEMO-001 ("Namespaces and autoload") states;
 * PSR-4 resolves every class under `domain/`.
 *
 * @internal
 */
#[CoversNothing]
final class DomainAutoloadTest extends TestCase
{
    private const string DOMAIN = 'Middag\Demo\Helpdesk\\';

    #[Test]
    public function theRootManifestMapsTheDomainAndEachShell(): void
    {
        $expected = [self::DOMAIN => 'domain/'];

        foreach ($this->shells() as $folder => $segment) {
            $expected[self::DOMAIN . 'Shell\\' . $segment . '\\'] = 'shells/' . $folder . '/src/';
        }

        $actual = $this->manifest(self::root() . '/composer.json')['autoload']['psr-4'] ?? [];
        ksort($expected);
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    #[Test]
    public function eachShellManifestMapsItsShellAndTheDomain(): void
    {
        foreach ($this->shells() as $folder => $segment) {
            $expected = [
                self::DOMAIN . 'Shell\\' . $segment . '\\' => 'src/',
                self::DOMAIN => $folder === 'wordpress' ? 'domain/src/' : 'domain/',
            ];
            $actual = $this->manifest(self::root() . '/shells/' . $folder . '/composer.json')['autoload']['psr-4'] ?? [];
            ksort($expected);
            ksort($actual);

            self::assertSame($expected, $actual, 'shells/' . $folder . '/composer.json');
        }
    }

    #[Test]
    public function psr4ResolvesEveryDomainClass(): void
    {
        $problems = [];
        $count = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::root() . '/domain', FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen(self::root() . '/domain/'));
            if (str_starts_with($relative, 'translations/')) {
                continue;
            }

            $class = self::DOMAIN . str_replace('/', '\\', substr($relative, 0, -4));
            ++$count;

            $source = (string) file_get_contents($file->getPathname());
            $declared = preg_match('/^namespace ([^;]+);/m', $source, $namespace) === 1 && preg_match('/^(?:final |abstract |readonly )*(?:class|interface|trait|enum) (\w+)/m', $source, $name) === 1
                ? $namespace[1] . '\\' . $name[1]
                : '';

            if ($declared !== $class || (!class_exists($class) && !interface_exists($class) && !trait_exists($class) && !enum_exists($class))) {
                $problems[] = $relative . ' does not declare ' . $class;
            }
        }

        self::assertGreaterThan(0, $count);
        self::assertSame([], $problems);
    }

    /**
     * @return array<string, string> folder => namespace segment of every shell folder that exists
     */
    private function shells(): array
    {
        return array_filter(ShellTable::TARGETS, static fn (string $folder): bool => is_dir(self::root() . '/shells/' . $folder), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(string $path): array
    {
        $data = json_decode((string) file_get_contents($path), true);
        self::assertIsArray($data);

        return $data;
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
