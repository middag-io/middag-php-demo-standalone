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
use SplFileInfo;

/**
 * The ids of the domain catalogue match `^[a-z][a-z0-9_]*$`, so Moodle accepts
 * them as string ids (DEMO-001, "Translations"), and every id the domain asks
 * for is in the catalogue. The artifact side (the built Moodle and WordPress
 * language files hold every id) runs with the host builds.
 *
 * @internal
 */
#[CoversNothing]
final class TranslationCatalogueTest extends TestCase
{
    private const string ID = '/^[a-z][a-z0-9_]*$/';

    #[Test]
    public function catalogueIdsAreHostStringIds(): void
    {
        $ids = $this->catalogueIds();

        self::assertNotSame([], $ids);
        self::assertSame([], array_values(array_filter($ids, static fn (string $id): bool => preg_match(self::ID, $id) !== 1)));
    }

    #[Test]
    public function everyIdTheDomainAsksForIsInTheCatalogue(): void
    {
        $asked = [];

        foreach ($this->domainFiles() as $path) {
            preg_match_all('/->(?:text|trans)\(\s*\'([^\']+)\'/', (string) file_get_contents($path), $matches);
            $asked = [...$asked, ...$matches[1]];
        }

        self::assertNotSame([], $asked);
        self::assertSame([], array_values(array_diff(array_unique($asked), $this->catalogueIds())));
    }

    /**
     * The ids of every catalogue file under `domain/translations/`, PHP or XLIFF.
     *
     * @return list<string>
     */
    private function catalogueIds(): array
    {
        $ids = [];

        foreach (glob(\dirname(__DIR__, 2) . '/domain/translations/helpdesk.*') ?: [] as $path) {
            if (str_ends_with($path, '.php')) {
                $catalogue = require $path;
                self::assertIsArray($catalogue, $path);
                $ids = [...$ids, ...array_map(strval(...), array_keys($catalogue))];
            } elseif (str_ends_with($path, '.xlf')) {
                preg_match_all('/<trans-unit[^>]*\bid="([^"]+)"/', (string) file_get_contents($path), $matches);
                $ids = [...$ids, ...$matches[1]];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<string>
     */
    private function domainFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/domain', FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
