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
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionAttribute;
use ReflectionClass;
use SplFileInfo;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A route path in `domain/` is relative to the prefix the shell mounts: it
 * carries no host prefix (DEMO-001, "Controllers and access": `/tickets`, never
 * `/local/middaghelpdesk/tickets`).
 *
 * @internal
 */
#[CoversNothing]
final class RoutePrefixTest extends TestCase
{
    /** Path fragments that belong to a host mount, never to a domain route. */
    private const string HOST_PREFIX = '#^/(local|admin|mod|blocks|wp-json|wp-admin|wp-content|wp-includes|build)(/|$)|middaghelpdesk|middag-helpdesk|middag_helpdesk|\.php(/|$)#i';

    #[Test]
    public function noDomainRoutePathCarriesAHostPrefix(): void
    {
        $paths = $this->domainRoutePaths();

        self::assertNotSame([], $paths);
        self::assertSame([], array_values(array_filter($paths, static fn (string $path): bool => self::hasHostPrefix($path))));
    }

    #[Test]
    public function theRuleRefusesTheHostMounts(): void
    {
        foreach (['/local/middaghelpdesk/tickets', '/wp-json/middag-helpdesk/v1/tickets', '/wp-admin/admin.php', '/admin/tickets', '/index.php/tickets'] as $path) {
            self::assertTrue(self::hasHostPrefix($path), $path);
        }

        foreach (['/tickets', '/api/tickets/{id}', '/help', '/localization'] as $path) {
            self::assertFalse(self::hasHostPrefix($path), $path);
        }
    }

    private static function hasHostPrefix(string $path): bool
    {
        return preg_match(self::HOST_PREFIX, $path) === 1;
    }

    /**
     * The path of every `#[Route]` in `domain/`, a class prefix joined to its actions.
     *
     * @return list<string>
     */
    private function domainRoutePaths(): array
    {
        $root = \dirname(__DIR__, 2) . '/domain';
        $paths = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/translations/')) {
                continue;
            }

            $class = 'Middag\Demo\Helpdesk\\' . str_replace('/', '\\', substr($file->getPathname(), \strlen($root) + 1, -4));
            if (!class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            $prefixes = array_map(static fn (ReflectionAttribute $attribute): string => (string) $attribute->newInstance()->path, $reflection->getAttributes(Route::class)) ?: [''];

            foreach ($reflection->getMethods() as $method) {
                foreach ($method->getAttributes(Route::class) as $attribute) {
                    foreach ($prefixes as $prefix) {
                        $paths[] = $prefix . $attribute->newInstance()->path;
                    }
                }
            }
        }

        return $paths;
    }
}
