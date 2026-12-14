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
use Middag\Demo\Build\LicenseRules;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use ZipArchive;

/**
 * The license set in the artifacts (DEMO-003, "What bin/build-target puts in
 * each zip"): the three zips are built from the committed locks, and each
 * carries the LICENSE of its target and the root NOTICE byte for byte, a
 * LICENSES/ text for every SPDX identifier in the shipped headers (the
 * WordPress zip also the GPL version 3 text), its shipped sources byte for
 * byte with their headers (domain/ keeps Apache-2.0 in the host zips), and
 * its vendored packages with their license files and under a license of the
 * target's list; a vendored package outside the list fails the build. The
 * npm packages of the ui bundle come from the module list the ui build writes
 * out of the module graph of the bundle: each zip carries it with
 * THIRD-PARTY-LICENSES.txt, a package outside the list fails the build, and the
 * Moodle zip lists domain/, the vendored and the npm packages in
 * thirdpartylibs.xml.
 *
 * @internal
 */
#[CoversNothing]
#[Group('build')]
final class BuildTargetLicenseTest extends TestCase
{
    private const array LICENSE_FILE = ['standalone' => 'LICENSE', 'moodle' => 'shells/moodle/LICENSE', 'wordpress' => 'shells/wordpress/LICENSE'];

    private const array PLUGIN_FOLDER = ['standalone' => '', 'moodle' => 'middaghelpdesk', 'wordpress' => 'middag-helpdesk'];

    /** Where the ui build lands in each zip. */
    private const array UI_TARGET = ['standalone' => 'public/build', 'moodle' => 'ui/dist', 'wordpress' => 'ui/dist'];

    /** The one npm package of the test bundle. */
    private const array UI_PACKAGE = ['name' => 'fake-ui-dependency', 'version' => '1.0.0', 'license' => 'MIT', 'modules' => 1];

    private static string $work = '';

    /** @var array<string, array<string, string>> target => zip entry (without the plugin folder) => contents */
    private static array $zips = [];

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-license-' . bin2hex(random_bytes(4));
        self::writeUiBundle(self::$work . '/ui');

        foreach (self::PLUGIN_FOLDER as $target => $folder) {
            $out = self::$work . '/' . $target . ($folder === '' ? '' : '/' . $folder);
            [$status, $output] = self::build(self::root(), $target, $out);
            self::assertSame(0, $status, $output);

            $zip = new ZipArchive();
            self::assertTrue($zip->open($out . '.zip') === true);
            $prefix = $folder === '' ? '' : $folder . '/';

            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = (string) $zip->getNameIndex($i);
                if (!str_ends_with($name, '/')) {
                    self::assertTrue($prefix === '' || str_starts_with($name, $prefix), $target . ': ' . $name . ' sits in the plugin folder');
                    self::$zips[$target][substr($name, \strlen($prefix))] = (string) $zip->getFromIndex($i);
                }
            }

            $zip->close();
        }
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
        foreach (self::$zips as $target => $zip) {
            self::assertArrayHasKey('LICENSE', $zip, $target);
            self::assertArrayHasKey('NOTICE', $zip, $target);
            self::assertSame($this->read(self::LICENSE_FILE[$target]), $zip['LICENSE'], $target);
            self::assertSame($this->read('NOTICE'), $zip['NOTICE'], $target);
        }
    }

    #[Test]
    public function licensesDirectoryHasEveryShippedId(): void
    {
        foreach (self::$zips as $target => $zip) {
            $ids = $target === 'wordpress' ? ['GPL-3.0-or-later' => true] : [];
            foreach ($this->shippedSources($target) as $contents) {
                foreach (LicenseRules::identifiers($contents) as $id) {
                    $ids[$id] = true;
                }
            }

            $texts = [];
            foreach ($zip as $name => $contents) {
                if (str_starts_with($name, 'LICENSES/')) {
                    $texts[basename($name, '.txt')] = true;
                    self::assertSame($this->read($name), $contents, $target . ': ' . $name . ' differs from the repository text');
                }
            }

            $ids = array_keys($ids);
            $texts = array_keys($texts);
            sort($ids);
            sort($texts);

            self::assertNotSame([], $ids, $target);
            self::assertSame($ids, $texts, $target);
        }
    }

    #[Test]
    public function wordpressZipHoldsGpl3Text(): void
    {
        self::assertSame($this->read('LICENSES/GPL-3.0-or-later.txt'), self::$zips['wordpress']['LICENSES/GPL-3.0-or-later.txt'] ?? null);
        self::assertSame($this->read('LICENSES/GPL-2.0-or-later.txt'), self::$zips['wordpress']['LICENSES/GPL-2.0-or-later.txt'] ?? null);
    }

    #[Test]
    public function domainKeepsItsApacheHeaders(): void
    {
        foreach (['moodle', 'wordpress'] as $target) {
            $domain = array_filter($this->shippedSources($target), static fn (string $name): bool => str_starts_with($name, 'domain/'), ARRAY_FILTER_USE_KEY);
            self::assertNotSame([], $domain, $target);

            foreach ($domain as $name => $contents) {
                self::assertSame(['Apache-2.0'], LicenseRules::identifiers($contents), $target . ': ' . $name);
                self::assertSame($this->read($name), $contents, $target . ': ' . $name . ' is the repository file byte for byte');
            }
        }
    }

    #[Test]
    public function buildNeverEditsHeaders(): void
    {
        foreach (self::PLUGIN_FOLDER as $target => $folder) {
            $sources = $this->shippedSources($target);
            self::assertNotSame([], $sources, $target);

            foreach ($sources as $name => $contents) {
                $path = str_starts_with($name, 'domain/') ? $name : 'shells/' . $target . '/' . $name;
                self::assertSame([], LicenseRules::headerViolations($path, $contents), $target . ': ' . $name);

                // A file of the tree ships unchanged; a file the build writes
                // (a language file) carries the header of its folder.
                if (is_file(self::root() . '/' . $path)) {
                    self::assertSame($this->read($path), $contents, $target . ': ' . $name . ' is the repository file byte for byte');
                }
            }
        }
    }

    #[Test]
    public function vendoredLicensesAreCompatibleWithTheTarget(): void
    {
        foreach (self::$zips as $target => $zip) {
            $installed = json_decode($zip['vendor/composer/installed.json'] ?? '', true);
            self::assertIsArray($installed, $target);

            $packages = [];
            foreach ($installed['packages'] as $package) {
                $packages[$package['name']] = ['license' => $package['license'] ?? []];
            }

            self::assertNotSame([], $packages, $target);
            self::assertSame([], LicenseRules::vendorLicenseProblems($packages, $target), $target);
        }
    }

    #[Test]
    public function refusedVendorLicenseFailsTheBuild(): void
    {
        $copy = self::$work . '/repo';
        foreach (['bin/build-target', 'bin/lib/LicenseRules.php', 'LICENSE', 'NOTICE', ...$this->tracked('LICENSES'), ...$this->tracked('domain'), ...$this->tracked('shells/standalone')] as $file) {
            if (!is_dir(\dirname($copy . '/' . $file))) {
                mkdir(\dirname($copy . '/' . $file), 0o755, true);
            }
            copy(self::root() . '/' . $file, $copy . '/' . $file);
        }
        exec('git -C ' . escapeshellarg($copy) . ' init -q && git -C ' . escapeshellarg($copy) . ' add -A', result_code: $status);
        self::assertSame(0, $status);

        // A locked package that declares a GPL version 2 only license: the
        // lock still matches composer.json, and the install takes the
        // declaration from the lock.
        $lockPath = $copy . '/shells/standalone/composer.lock';
        $lock = json_decode((string) file_get_contents($lockPath), true);
        self::assertIsArray($lock);
        $lock['packages'][0]['license'] = ['GPL-2.0-only'];
        $refused = $lock['packages'][0]['name'];
        file_put_contents($lockPath, json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

        [$status, $output] = self::build($copy, 'standalone', self::$work . '/refused', ['--no-zip']);
        self::assertNotSame(0, $status, 'a vendored package outside the list fails the build');
        self::assertStringContainsString($refused . ' is under GPL-2.0-only, outside the list of the standalone target', $output);
    }

    #[Test]
    public function moodleZipHasThirdpartylibs(): void
    {
        $zip = self::$zips['moodle'];
        self::assertArrayHasKey('thirdpartylibs.xml', $zip);
        $xml = simplexml_load_string($zip['thirdpartylibs.xml']);
        self::assertNotFalse($xml);

        $libraries = [];
        foreach ($xml->library as $library) {
            $libraries[$library->location . ' ' . $library->name] = [(string) $library->license, (string) $library->licenseversion, (string) $library->version];
        }

        self::assertSame(['Apache', '2.0'], \array_slice($libraries['domain middag-io/demo-standalone domain'] ?? [], 0, 2));
        self::assertSame(['MIT', '', '1.0.0'], $libraries['ui/dist fake-ui-dependency'] ?? null, 'the npm package of the bundle is listed');

        $installed = json_decode($zip['vendor/composer/installed.json'] ?? '', true);
        self::assertIsArray($installed);
        foreach ($installed['packages'] as $package) {
            $entry = $libraries['vendor/' . $package['name'] . ' ' . $package['name']] ?? null;
            self::assertNotNull($entry, $package['name'] . ' is listed');
            self::assertNotSame('', $entry[0], $package['name'] . ' has a Moodle license name');
            self::assertSame($package['version'], $entry[2], $package['name']);
        }
        self::assertCount(\count($installed['packages']) + 2, $libraries);

        self::assertArrayNotHasKey('thirdpartylibs.xml', self::$zips['standalone']);
        self::assertArrayNotHasKey('thirdpartylibs.xml', self::$zips['wordpress']);

        // The ids of the lists map to Moodle's vocabulary; any other id does not.
        self::assertSame(['BSD', '3-Clause'], LicenseRules::moodleLicense(['BSD-3-Clause']));
        self::assertSame(['MIT/ISC', ''], LicenseRules::moodleLicense(['MIT AND ISC']));
        self::assertSame(['SIL OFL', '1.1'], LicenseRules::moodleLicense(['OFL-1.1']));
        self::assertSame(['LGPL', '2.1+'], LicenseRules::moodleLicense(['LGPL-2.1+']));
        self::assertSame(['MIT', ''], LicenseRules::moodleLicense(['GPL-2.0-only', 'MIT']), 'a Composer array keeps the alternative that maps');
        self::assertNull(LicenseRules::moodleLicense(['Remix Icon License 1.0']));
        self::assertNull(LicenseRules::moodleLicense(['MIT AND proprietary']));
    }

    #[Test]
    public function thirdpartylibsIsNotCommitted(): void
    {
        self::assertSame([], array_values(array_filter($this->tracked('.'), static fn (string $file): bool => basename($file) === 'thirdpartylibs.xml')));
    }

    #[Test]
    public function npmLicensesAreCompatibleWithTheTarget(): void
    {
        foreach (self::$zips as $target => $zip) {
            $list = json_decode($zip[self::UI_TARGET[$target] . '/.vite/third-party.json'] ?? '', true);
            self::assertSame([self::UI_PACKAGE], $list, $target);
            self::assertArrayHasKey(self::UI_TARGET[$target] . '/THIRD-PARTY-LICENSES.txt', $zip, $target);
        }

        // A bundled package under a refused license fails the build.
        $refused = self::$work . '/refused-ui';
        self::writeUiBundle($refused, (string) file_get_contents(self::root() . '/tests/Build/Fixtures/License/third-party-refused.json.fixture'));
        [$status, $output] = self::build(self::root(), 'moodle', self::$work . '/refused-npm/middaghelpdesk', ['--no-zip'], $refused);
        self::assertNotSame(0, $status, 'a bundled package outside the list fails the build');
        self::assertStringContainsString('npm licenses: acme-gpl-only@1.0.0 is under GPL-2.0-only, outside the list of the moodle target', $output);

        // A bundle with a script and no module list fails the build.
        $unlisted = self::$work . '/unlisted-ui';
        mkdir($unlisted, 0o755, true);
        file_put_contents($unlisted . '/app.js', "console.log('ui');\n");
        [$status, $output] = self::build(self::root(), 'standalone', self::$work . '/unlisted', ['--no-zip'], $unlisted);
        self::assertNotSame(0, $status, 'a bundle without its module list fails the build');
        self::assertStringContainsString('the ui bundle has no module list of its npm packages', $output);

        self::assertSame(['p@1 declares no license'], LicenseRules::npmLicenseProblems([['name' => 'p', 'version' => '1', 'license' => '']], 'standalone'));
        self::assertSame([], LicenseRules::npmLicenseProblems([['name' => 'v', 'version' => '1', 'license' => 'MIT AND ISC'], ['name' => 'f', 'version' => '1', 'license' => 'OFL-1.1']], 'wordpress'));
    }

    /**
     * The module list of the real ui build (`npm run build:dist`): every
     * bundled package is in the list of each target, the d3 modules count
     * under their own ISC license, and no icon set under a non-free license
     * is bundled. A local run without the build skips; with
     * DEMO_REQUIRE_UI_DIST=1, as the CI job "License of the real ui bundle"
     * sets it, a missing build fails instead.
     */
    #[Test]
    public function theRealUiBundleListsOnlyAcceptedPackages(): void
    {
        $dist = self::root() . '/ui/dist';
        if (!is_file($dist . '/.vite/third-party.json')) {
            if (getenv('DEMO_REQUIRE_UI_DIST') === '1') {
                self::fail('ui/dist is not built (npm run build:dist), and DEMO_REQUIRE_UI_DIST=1 asks for the real bundle');
            }

            self::markTestSkipped('ui/dist is not built (npm run build:dist)');
        }

        $list = json_decode((string) file_get_contents($dist . '/.vite/third-party.json'), true);
        self::assertIsArray($list);
        self::assertNotSame([], $list);
        self::assertFileExists($dist . '/THIRD-PARTY-LICENSES.txt');

        foreach (array_keys(self::PLUGIN_FOLDER) as $target) {
            self::assertSame([], LicenseRules::npmLicenseProblems($list, $target), $target);
        }

        $licenses = array_column($list, 'license', 'name');
        self::assertArrayNotHasKey('@remixicon/react', $licenses);
        self::assertSame('Apache-2.0', $licenses['@middag-io/react'] ?? null);
        foreach ($licenses as $name => $license) {
            if (str_starts_with($name, 'd3-')) {
                self::assertSame('ISC', $license, $name);
            }
        }
        self::assertArrayHasKey('d3-scale', $licenses, 'the charts bundle the d3 modules of victory-vendor');
    }

    #[Test]
    public function composerLicenseArraysAndDeprecatedIdsAreNormalised(): void
    {
        self::assertSame('GPL-2.0-only', LicenseRules::normaliseLicense('GPL-2.0'));
        self::assertSame('GPL-3.0-only', LicenseRules::normaliseLicense('GPL-3.0'));
        self::assertSame('LGPL-2.1-or-later', LicenseRules::normaliseLicense('LGPL-2.1+'));
        self::assertSame('GPL-2.0-or-later', LicenseRules::normaliseLicense('GPL-2.0+'));
        self::assertSame('MIT', LicenseRules::normaliseLicense('MIT'));

        $standalone = LicenseRules::VENDOR_LICENSES['standalone'];
        $host = LicenseRules::VENDOR_LICENSES['moodle'];
        self::assertSame(LicenseRules::VENDOR_LICENSES['moodle'], LicenseRules::VENDOR_LICENSES['wordpress']);

        // A Composer array means "or": one element in the list is enough.
        self::assertTrue(LicenseRules::licenseAccepted(['GPL-2.0-only', 'MIT'], $standalone));
        self::assertFalse(LicenseRules::licenseAccepted(['GPL-2.0-only', 'AGPL-3.0-only'], $host));
        // An OR expression passes on the same rule; AND needs every operand.
        self::assertTrue(LicenseRules::licenseAccepted(['(GPL-2.0-only OR MIT)'], $standalone));
        self::assertTrue(LicenseRules::licenseAccepted(['MIT AND ISC'], $standalone));
        self::assertFalse(LicenseRules::licenseAccepted(['MIT AND GPL-2.0-only'], $host));
        self::assertFalse(LicenseRules::licenseAccepted(['GPL-2.0-or-later WITH Classpath-exception-2.0'], $host));
        // A font under the SIL Open Font License ships in every zip.
        self::assertTrue(LicenseRules::licenseAccepted(['OFL-1.1'], $standalone));
        self::assertTrue(LicenseRules::licenseAccepted(['OFL-1.1'], $host));
        // Deprecated and "+" ids are normalised before the comparison.
        self::assertFalse(LicenseRules::licenseAccepted(['GPL-2.0'], $host), 'GPL-2.0 is GPL-2.0-only');
        self::assertFalse(LicenseRules::licenseAccepted(['GPL-3.0'], $host), 'GPL-3.0 is GPL-3.0-only');
        self::assertTrue(LicenseRules::licenseAccepted(['GPL-2.0+'], $host));
        self::assertFalse(LicenseRules::licenseAccepted(['GPL-2.0+'], $standalone), 'the standalone zip takes no GPL');
        self::assertTrue(LicenseRules::licenseAccepted(['LGPL-2.1+'], $standalone));
        self::assertFalse(LicenseRules::licenseAccepted(['proprietary'], $host));

        self::assertSame(['acme/none declares no license'], LicenseRules::vendorLicenseProblems(['acme/none' => ['license' => []]], 'standalone'));
    }

    #[Test]
    public function vendorKeepsItsLicenseAndNoticeFiles(): void
    {
        foreach (self::PLUGIN_FOLDER as $target => $folder) {
            $directory = self::$work . '/' . $target . ($folder === '' ? '' : '/' . $folder);
            $installed = [];

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory . '/vendor', FilesystemIterator::SKIP_DOTS)) as $entry) {
                if ($entry instanceof SplFileInfo && $entry->isFile() && self::isLicenseFile($entry->getFilename())) {
                    $installed[] = substr($entry->getPathname(), \strlen($directory) + 1);
                }
            }

            $zipped = array_values(array_filter(array_keys(self::$zips[$target]), static fn (string $name): bool => str_starts_with($name, 'vendor/') && self::isLicenseFile(basename($name))));
            sort($installed);
            sort($zipped);

            self::assertNotSame([], $installed, $target);
            self::assertSame($installed, $zipped, $target . ': the zip holds every license file composer installed');
            self::assertContains('vendor/symfony/http-kernel/LICENSE', $zipped, $target);
        }
    }

    /**
     * A ui bundle for the build: one script and the module list the ui build
     * writes (one MIT package unless `$list` says otherwise).
     */
    public static function writeUiBundle(string $directory, ?string $list = null): void
    {
        mkdir($directory . '/.vite', 0o755, true);
        file_put_contents($directory . '/app.js', "console.log('ui');\n");
        file_put_contents($directory . '/.vite/third-party.json', $list ?? json_encode([self::UI_PACKAGE], JSON_PRETTY_PRINT) . "\n");
        file_put_contents($directory . '/THIRD-PARTY-LICENSES.txt', "fake-ui-dependency 1.0.0 (MIT)\n");
    }

    private static function isLicenseFile(string $name): bool
    {
        return preg_match('/^(LICENSE|LICENCE|COPYING|NOTICE)(\.[A-Za-z]+)?$/i', $name) === 1;
    }

    /**
     * @param list<string> $options
     *
     * @return array{int, string}
     */
    private static function build(string $root, string $target, string $out, array $options = [], ?string $ui = null): array
    {
        $cache = getenv('COMPOSER_CACHE_DIR') ?: trim((string) shell_exec('composer config --global cache-dir 2>/dev/null'));
        $command = ($cache !== '' ? 'COMPOSER_CACHE_DIR=' . escapeshellarg($cache) . ' ' : '')
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/build-target') . ' ' . $target
            . ' --out=' . escapeshellarg($out) . ' --ui-dist=' . escapeshellarg($ui ?? self::$work . '/ui')
            . ($options === [] ? '' : ' ' . implode(' ', $options)) . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    /**
     * @return array<string, string> the covered files of a zip outside vendor/ and the ui build
     */
    private function shippedSources(string $target): array
    {
        return array_filter(
            self::$zips[$target],
            static fn (string $contents, string $name): bool => !str_starts_with($name, 'vendor/') && !str_starts_with($name, 'public/build/') && !str_starts_with($name, 'ui/dist/') && LicenseRules::isCovered($name, $contents),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @return list<string>
     */
    private function tracked(string $path): array
    {
        exec('git -C ' . escapeshellarg(self::root()) . ' ls-files -- ' . escapeshellarg($path), $output);

        return $output;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents(self::root() . '/' . $path);
        self::assertIsString($contents, $path . ' is missing');

        return $contents;
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
