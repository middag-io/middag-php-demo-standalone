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

namespace Middag\Demo\Helpdesk\Tests\Build;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The license set in the artifact (DEMO-003, "What bin/build-target puts in
 * each zip"): the LICENSE of the target and the root NOTICE byte for byte, a
 * LICENSES/ text for every SPDX identifier in the shipped headers, and the
 * headers of the shipped files untouched. The standalone target is built
 * here; the host targets join with their shells.
 *
 * @internal
 */
#[CoversNothing]
#[Group('build')]
final class BuildTargetLicenseTest extends TestCase
{
    private static string $work = '';

    /** @var array<string, string> zip entry => contents */
    private static array $zip = [];

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-license-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/app.js', "console.log('ui');\n");

        $root = \dirname(__DIR__, 2);
        $cache = getenv('COMPOSER_CACHE_DIR') ?: trim((string) shell_exec('composer config --global cache-dir 2>/dev/null'));
        $command = ($cache !== '' ? 'COMPOSER_CACHE_DIR=' . escapeshellarg($cache) . ' ' : '')
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/build-target') . ' standalone'
            . ' --out=' . escapeshellarg(self::$work . '/standalone') . ' --ui-dist=' . escapeshellarg(self::$work . '/ui') . ' 2>&1';
        exec($command, $output, $status);
        self::assertSame(0, $status, implode("\n", $output));

        $zip = new ZipArchive();
        self::assertTrue($zip->open(self::$work . '/standalone.zip') === true);

        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            if (!str_ends_with($name, '/')) {
                self::$zip[$name] = (string) $zip->getFromIndex($i);
            }
        }

        $zip->close();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work !== '' && is_dir(self::$work)) {
            exec('rm -rf ' . escapeshellarg(self::$work));
        }
    }

    #[Test]
    public function eachZipCarriesItsLicenseAndNotice(): void
    {
        self::assertArrayHasKey('LICENSE', self::$zip);
        self::assertArrayHasKey('NOTICE', self::$zip);
        self::assertSame($this->read('LICENSE'), self::$zip['LICENSE']);
        self::assertSame($this->read('NOTICE'), self::$zip['NOTICE']);
    }

    #[Test]
    public function licensesDirectoryHasEveryShippedId(): void
    {
        $ids = [];
        foreach ($this->shippedSources() as $contents) {
            if (preg_match('/^(?:\/\/|#) ' . preg_quote(LicenseRules::ID_TAG, '/') . ' (\S+)$/m', $contents, $match) === 1) {
                $ids[$match[1]] = true;
            }
        }

        $texts = [];
        foreach (self::$zip as $name => $contents) {
            if (str_starts_with($name, 'LICENSES/')) {
                $texts[basename($name, '.txt')] = true;
                self::assertSame($this->read($name), $contents, $name . ' differs from the repository text');
            }
        }

        $ids = array_keys($ids);
        $texts = array_keys($texts);
        sort($ids);
        sort($texts);

        self::assertNotSame([], $ids);
        self::assertSame($ids, $texts);
    }

    #[Test]
    public function buildNeverEditsHeaders(): void
    {
        $sources = $this->shippedSources();
        self::assertNotSame([], $sources);

        foreach ($sources as $name => $contents) {
            self::assertSame([], LicenseRules::headerViolations(str_starts_with($name, 'domain/') ? $name : 'shells/standalone/' . $name, $contents));
        }
    }

    /**
     * @return array<string, string> the covered files of the zip outside vendor/
     */
    private function shippedSources(): array
    {
        return array_filter(
            self::$zip,
            static fn (string $contents, string $name): bool => !str_starts_with($name, 'vendor/') && !str_starts_with($name, 'public/build/') && LicenseRules::isCovered($name, $contents),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(\dirname(__DIR__, 2) . '/' . $path);
        self::assertIsString($contents, $path . ' is missing');

        return $contents;
    }
}
