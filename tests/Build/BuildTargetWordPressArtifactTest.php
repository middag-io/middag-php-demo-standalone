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
use ZipArchive;

/**
 * The WordPress artifact of bin/build-target (DEMO-001, "Loading the domain
 * without a copy"; DEMO-003): the plugin header at the plugin root beside
 * domain/ (byte for byte, minus the seeders), src/ and the ui build; the
 * language files of the catalogue; the GPL LICENSE of the shell and the GPL
 * version 3 text its note points to; a vendor/ without development packages
 * and without Action Scheduler, which the site installs as a plugin; the test
 * seeder not shipped; a zip whose top folder is the plugin slug.
 *
 * @internal
 */
#[CoversNothing]
final class BuildTargetWordPressArtifactTest extends TestCase
{
    private static string $work = '';

    private static string $plugin = '';

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-wordpress-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/manifest.json', "{}\n");
        self::$plugin = self::$work . '/out/middag-helpdesk';

        [$status, $output] = self::build(self::$plugin, self::$work . '/ui');

        self::assertSame(0, $status, $output);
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
    public function hostMetadataAtPluginRoot(): void
    {
        foreach (['middag-helpdesk.php', 'uninstall.php', 'src/Kernel.php', 'ui/dist/manifest.json', 'vendor/autoload.php', 'domain/HelpdeskModule.php'] as $file) {
            self::assertFileExists(self::$plugin . '/' . $file);
        }

        $header = (string) file_get_contents(self::$plugin . '/middag-helpdesk.php', false, null, 0, 8192);
        self::assertMatchesRegularExpression('/^ \* Plugin Name: .+$/m', $header);
        self::assertMatchesRegularExpression('/^ \* Text Domain: middag-helpdesk$/m', $header);
        self::assertMatchesRegularExpression('/^ \* License: GPL-2\.0-or-later$/m', $header);
    }

    #[Test]
    public function domainIsByteIdentical(): void
    {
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
        self::assertFileDoesNotExist(self::$plugin . '/dev/seed-users.php');
        self::assertDirectoryDoesNotExist(self::$plugin . '/tests');
        self::assertDirectoryDoesNotExist(self::$plugin . '/vendor/bin');
    }

    #[Test]
    public function noDevPackagesAndNoActionScheduler(): void
    {
        $installed = json_decode((string) file_get_contents(self::$plugin . '/vendor/composer/installed.json'), true);
        self::assertIsArray($installed);
        self::assertFalse($installed['dev']);
        self::assertSame([], $installed['dev-package-names']);

        $names = array_column($installed['packages'], 'name');
        self::assertContains('middag-io/wordpress', $names);
        self::assertNotContains('woocommerce/action-scheduler', $names, 'Action Scheduler is a plugin of the site, never in vendor/');
        self::assertNotContains('doctrine/dbal', $names);
        self::assertDirectoryDoesNotExist(self::$plugin . '/vendor/phpunit/phpunit');
    }

    #[Test]
    public function theLanguageFilesHoldTheCatalogue(): void
    {
        self::assertFileExists(self::$plugin . '/languages/middag-helpdesk-en_US.po');
        self::assertFileExists(self::$plugin . '/languages/middag-helpdesk-en_US.mo');
    }

    #[Test]
    public function theLicenceIsTheGplOfTheShellWithTheGpl3Text(): void
    {
        self::assertFileEquals(self::root() . '/shells/wordpress/LICENSE', self::$plugin . '/LICENSE');
        self::assertFileEquals(self::root() . '/LICENSES/GPL-2.0-or-later.txt', self::$plugin . '/LICENSES/GPL-2.0-or-later.txt');
        self::assertFileEquals(self::root() . '/LICENSES/GPL-3.0-or-later.txt', self::$plugin . '/LICENSES/GPL-3.0-or-later.txt');
        self::assertFileEquals(self::root() . '/NOTICE', self::$plugin . '/NOTICE');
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
        self::assertSame(['middag-helpdesk'], array_keys($tops));
    }

    /**
     * @param list<string> $options
     *
     * @return array{int, string}
     */
    public static function build(string $out, string $ui, array $options = [], string $target = 'wordpress'): array
    {
        $cache = getenv('COMPOSER_CACHE_DIR') ?: trim((string) shell_exec('composer config --global cache-dir 2>/dev/null'));
        $command = ($cache !== '' ? 'COMPOSER_CACHE_DIR=' . escapeshellarg($cache) . ' ' : '')
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::root() . '/bin/build-target') . ' ' . $target
            . ' --out=' . escapeshellarg($out) . ' --ui-dist=' . escapeshellarg($ui)
            . ($options === [] ? '' : ' ' . implode(' ', $options)) . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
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
