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

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;
use ZipArchive;

/**
 * The Moodle plugin `bin/build-target moodle` makes (DEMO-001, "Loading the
 * domain without a copy" and "Translations"): the shell at the plugin root,
 * `domain/` byte for byte without its seeders, the language file written
 * from the host strings and the catalogue, the GPL licence, a vendor/ without
 * development packages, and a zip whose top folder is the plugin folder.
 *
 * @internal
 */
#[CoversNothing]
final class BuildTargetMoodleArtifactTest extends TestCase
{
    private static string $work = '';

    private static string $plugin = '';

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-moodle-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/manifest.json', "{}\n");
        self::$plugin = self::$work . '/out/middaghelpdesk';

        $cache = getenv('COMPOSER_CACHE_DIR') ?: trim((string) shell_exec('composer config --global cache-dir 2>/dev/null'));
        $command = ($cache !== '' ? 'COMPOSER_CACHE_DIR=' . escapeshellarg($cache) . ' ' : '')
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/bin/build-target') . ' moodle'
            . ' --out=' . escapeshellarg(self::$plugin) . ' --ui-dist=' . escapeshellarg(self::$work . '/ui') . ' 2>&1';
        exec($command, $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work !== '' && is_dir(self::$work)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }

            rmdir(self::$work);
        }
    }

    #[Test]
    public function theShellSitsAtThePluginRootWithTheDomainAndTheUiBuild(): void
    {
        foreach (['version.php', 'lib.php', 'index.php', 'db/install.xml', 'db/access.php', 'classes/privacy/provider.php', 'src/Bootstrap.php', 'ui/dist/manifest.json', 'vendor/autoload.php'] as $file) {
            self::assertFileExists(self::$plugin . '/' . $file);
        }

        foreach ($this->tracked('domain') as $file) {
            if (str_starts_with($file, 'domain/Seed/')) {
                self::assertFileDoesNotExist(self::$plugin . '/' . $file, 'the seeders are not shipped');

                continue;
            }

            self::assertFileEquals(self::root() . '/' . $file, self::$plugin . '/' . $file);
        }
    }

    #[Test]
    public function theTestSeederAndTheTestsAreNotShipped(): void
    {
        self::assertFileDoesNotExist(self::$plugin . '/cli/seed.php');
        self::assertDirectoryDoesNotExist(self::$plugin . '/tests');
        self::assertDirectoryDoesNotExist(self::$plugin . '/vendor/bin');
    }

    #[Test]
    public function theLanguageFileHoldsEveryHostStringAndEveryCatalogueId(): void
    {
        $string = [];
        if (!\defined('MOODLE_INTERNAL')) {
            \define('MOODLE_INTERNAL', true);
        }

        require self::$plugin . '/lang/en/local_middaghelpdesk.php';

        /** @var array<string, string> $host */
        $host = require self::root() . '/shells/moodle/strings/en.php';
        foreach ($host as $id => $text) {
            self::assertSame($text, $string[$id] ?? null, $id);
        }

        $catalogue = new SimpleXMLElement((string) file_get_contents(self::root() . '/domain/translations/helpdesk.en.xlf'));
        $catalogue->registerXPathNamespace('x', 'urn:oasis:names:tc:xliff:document:1.2');

        $units = $catalogue->xpath('//x:trans-unit') ?: [];
        self::assertNotSame([], $units);

        foreach ($units as $unit) {
            self::assertSame((string) $unit->target, $string[(string) $unit['id']] ?? null, (string) $unit['id']);
        }

        self::assertCount(\count($host) + \count($units), $string, 'nothing else');
    }

    #[Test]
    public function theLicenceIsTheGplOfTheShell(): void
    {
        self::assertFileEquals(self::root() . '/shells/moodle/LICENSE', self::$plugin . '/LICENSE');
        self::assertFileExists(self::$plugin . '/LICENSES/GPL-3.0-or-later.txt');
    }

    #[Test]
    public function noDevPackages(): void
    {
        $installed = json_decode((string) file_get_contents(self::$plugin . '/vendor/composer/installed.json'), true);
        self::assertIsArray($installed);
        self::assertFalse($installed['dev']);
        self::assertContains('middag-io/moodle', array_column($installed['packages'], 'name'));
        self::assertDirectoryDoesNotExist(self::$plugin . '/vendor/phpunit/phpunit');
    }

    #[Test]
    public function theZipHoldsThePluginFolder(): void
    {
        $zip = new ZipArchive();
        self::assertTrue($zip->open(self::$plugin . '.zip'));

        $tops = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $tops[explode('/', (string) $zip->getNameIndex($i))[0]] = true;
        }

        $zip->close();
        self::assertSame(['middaghelpdesk'], array_keys($tops));
    }

    /**
     * @return list<string>
     */
    private function tracked(string $path): array
    {
        exec('git -C ' . escapeshellarg(self::root()) . ' ls-files -- ' . escapeshellarg($path), $output);

        return $output;
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
