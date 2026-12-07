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
use Middag\Demo\Helpdesk\Tests\Architecture\ShellTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The artifact `bin/build-target` makes (DEMO-001, "Loading the domain without
 * a copy"): `domain/` byte for byte minus `domain/Seed/`, a no-dev `vendor/`,
 * no local file, no file DEMO-002 marks "Shipped: no"; two builds give the same
 * `installed.json`; a missing or stale lock fails the build. The standalone
 * target is built here; the host targets join with their shells. The ui bundle
 * is a stand-in directory, so the bundle checks are not part of this class.
 *
 * @internal
 */
#[CoversNothing]
#[Group('build')]
final class BuildTargetArtifactTest extends TestCase
{
    private static string $work = '';

    private static string $artifact = '';

    /** @var list<string> the files of the artifact right after the build, before anything runs in it */
    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/app.js', "console.log('ui');\n");

        [$status, $output] = self::build(self::root(), self::$work . '/standalone');
        self::assertSame(0, $status, $output);

        self::$artifact = self::$work . '/standalone';
        self::$files = self::listFiles(self::$artifact);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$work !== '' && is_dir(self::$work)) {
            self::removeTree(self::$work);
        }
    }

    #[Test]
    public function standalone(): void
    {
        self::assertFileExists(self::$artifact . '.zip');
        self::assertContains('app.php', self::$files);
        self::assertContains('public/index.php', self::$files);
        self::assertContains('public/build/app.js', self::$files);
        self::assertContains('vendor/autoload.php', self::$files);

        // The artifact boots on its own vendor/.
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::$artifact . '/bin/console') . ' list --raw 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
        self::assertStringContainsString('install:db', implode("\n", $output));
        self::assertStringNotContainsString('seed:demo', implode("\n", $output));
    }

    #[Test]
    public function domainIsByteIdentical(): void
    {
        $expected = [];
        foreach ($this->trackedDomainFiles() as $file) {
            if (!str_starts_with($file, 'domain/Seed/')) {
                $expected[$file] = hash_file('sha256', self::root() . '/' . $file);
            }
        }

        $actual = [];
        foreach (self::$files as $file) {
            if (str_starts_with($file, 'domain/')) {
                $actual[$file] = hash_file('sha256', self::$artifact . '/' . $file);
            }
        }

        ksort($expected);
        ksort($actual);
        self::assertNotSame([], $expected);
        self::assertSame($expected, $actual);
    }

    #[Test]
    public function noDevPackages(): void
    {
        $installed = json_decode((string) file_get_contents(self::$artifact . '/vendor/composer/installed.json'), true);
        self::assertIsArray($installed);
        self::assertFalse($installed['dev']);
        self::assertSame([], $installed['dev-package-names']);

        foreach (['phpunit/phpunit', 'filp/whoops'] as $package) {
            self::assertDirectoryDoesNotExist(self::$artifact . '/vendor/' . $package);
        }

        // symfony/var-dumper ships only as a runtime requirement of symfony/error-handler.
        $requiredBy = array_keys(array_filter(
            array_column($installed['packages'], 'require', 'name'),
            static fn (mixed $require): bool => \is_array($require) && \array_key_exists('symfony/var-dumper', $require),
        ));
        self::assertTrue(!is_dir(self::$artifact . '/vendor/symfony/var-dumper') || $requiredBy !== [], 'symfony/var-dumper is shipped only when a runtime package requires it');
    }

    #[Test]
    public function noLocalFiles(): void
    {
        $refused = array_values(array_filter(
            self::$files,
            static fn (string $file): bool => preg_match('#(^|/)\.env[^/]*$#', $file) === 1
                || str_starts_with($file, 'var/')
                || str_starts_with($file, 'vendor/bin/')
                || str_starts_with($file, 'tests/')
                || basename($file) === 'auth.json'
                || str_ends_with($file, '.sqlite'),
        ));

        self::assertSame([], $refused);
        self::assertDirectoryDoesNotExist(self::$artifact . '/vendor/bin');

        $links = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::$artifact, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
            if ($entry instanceof SplFileInfo && $entry->isLink()) {
                $links[] = $entry->getPathname();
            }
        }

        self::assertSame([], $links);
    }

    #[Test]
    public function seedersAreNotShipped(): void
    {
        $record = (string) file_get_contents(self::root() . '/docs/decisions/DEMO-002-shell-boundary.md');
        $notShipped = [];

        foreach (ShellTable::classRows($record, 'standalone') as $class => $row) {
            if ($row['shipped'] === 'no') {
                $notShipped[] = 'src/' . str_replace('\\', '/', substr($class, \strlen('Middag\Demo\Helpdesk\Shell\Standalone\\'))) . '.php';
            }
        }

        foreach (ShellTable::fileRows($record, 'standalone') as $file => $row) {
            if ($row['shipped'] === 'no') {
                $notShipped[] = $file;
            }
        }

        self::assertContains('src/Seed/UserSeeder.php', $notShipped);
        self::assertSame([], array_values(array_intersect($notShipped, self::$files)));
        self::assertSame([], array_values(array_filter(self::$files, static fn (string $file): bool => str_starts_with($file, 'domain/Seed/'))));
    }

    #[Test]
    public function anArtifactWithoutItsVendorFailsInsteadOfReachingOutside(): void
    {
        // An autoloader two levels above the artifact, where the working-tree
        // fallback looks: the artifact must not load it.
        $copy = self::$work . '/outside/standalone';
        mkdir(self::$work . '/vendor', 0o755, true);
        file_put_contents(self::$work . '/vendor/autoload.php', "<?php echo 'outside vendor loaded'; exit(0);\n");
        foreach (self::$files as $file) {
            if (str_starts_with($file, 'vendor/')) {
                continue;
            }
            if (!is_dir(\dirname($copy . '/' . $file))) {
                mkdir(\dirname($copy . '/' . $file), 0o755, true);
            }
            copy(self::$artifact . '/' . $file, $copy . '/' . $file);
        }

        foreach (['bin/console', 'public/index.php'] as $entry) {
            $output = [];
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($copy . '/' . $entry) . ' 2>&1', $output, $status);

            self::assertSame(1, $status, $entry . ': ' . implode("\n", $output));
            self::assertStringContainsString('vendor/autoload.php is missing', implode("\n", $output), $entry);
            self::assertStringNotContainsString('outside vendor loaded', implode("\n", $output), $entry);
        }
    }

    #[Test]
    public function uiBundleIsIdentical(): void
    {
        $bundles = ['standalone' => $this->bundleHash(self::$artifact . '/public/build')];

        foreach (['moodle' => 'middaghelpdesk', 'wordpress' => 'middag-helpdesk'] as $target => $folder) {
            [$status, $output] = self::build(self::root(), self::$work . '/' . $target . '/' . $folder, ['--no-zip'], $target);
            self::assertSame(0, $status, $output);
            $bundles[$target] = $this->bundleHash(self::$work . '/' . $target . '/' . $folder . '/ui/dist');
        }

        self::assertNotSame([], self::listFiles(self::$artifact . '/public/build'));
        self::assertSame([$bundles['standalone']], array_values(array_unique($bundles)), 'the three artifacts carry the same ui bundle');
    }

    #[Test]
    public function buildIsReproducible(): void
    {
        [$status, $output] = self::build(self::root(), self::$work . '/second', ['--no-zip']);
        self::assertSame(0, $status, $output);

        self::assertFileEquals(self::$artifact . '/vendor/composer/installed.json', self::$work . '/second/vendor/composer/installed.json');
    }

    #[Test]
    public function staleLockFailsTheBuild(): void
    {
        $copy = self::$work . '/repo';
        foreach (['bin/build-target', 'tests/Build/LicenseRules.php', 'LICENSE', 'NOTICE', ...$this->tracked('LICENSES'), ...$this->trackedDomainFiles(), ...$this->tracked('shells/standalone')] as $file) {
            if (!is_dir(\dirname($copy . '/' . $file))) {
                mkdir(\dirname($copy . '/' . $file), 0o755, true);
            }
            copy(self::root() . '/' . $file, $copy . '/' . $file);
        }
        exec('git -C ' . escapeshellarg($copy) . ' init -q && git -C ' . escapeshellarg($copy) . ' add -A', result_code: $status);
        self::assertSame(0, $status);

        $manifest = $copy . '/shells/standalone/composer.json';
        $data = json_decode((string) file_get_contents($manifest), true);
        self::assertIsArray($data);
        $data['require']['symfony/lock'] = '^7.4';
        file_put_contents($manifest, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        [$status, $output] = self::build($copy, self::$work . '/stale', ['--no-zip']);
        self::assertNotSame(0, $status, 'a stale lock fails the build');
        self::assertStringContainsString('the lock does not match composer.json', $output);

        unlink($copy . '/shells/standalone/composer.lock');
        [$status, $output] = self::build($copy, self::$work . '/missing', ['--no-zip']);
        self::assertNotSame(0, $status, 'a missing lock fails the build');
        self::assertStringContainsString('composer.lock is missing', $output);
    }

    /**
     * @param list<string> $options
     *
     * @return array{int, string}
     */
    private static function build(string $root, string $out, array $options = [], string $target = 'standalone'): array
    {
        $cache = getenv('COMPOSER_CACHE_DIR') ?: trim((string) shell_exec('composer config --global cache-dir 2>/dev/null'));
        $command = ($cache !== '' ? 'COMPOSER_CACHE_DIR=' . escapeshellarg($cache) . ' ' : '')
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/build-target') . ' ' . $target
            . ' --out=' . escapeshellarg($out) . ' --ui-dist=' . escapeshellarg(self::$work . '/ui')
            . ($options === [] ? '' : ' ' . implode(' ', $options)) . ' 2>&1';
        exec($command, $output, $status);

        return [$status, implode("\n", $output)];
    }

    /**
     * @return list<string>
     */
    private function trackedDomainFiles(): array
    {
        return $this->tracked('domain');
    }

    /**
     * @return list<string>
     */
    private function tracked(string $path): array
    {
        exec('git -C ' . escapeshellarg(self::root()) . ' ls-files -- ' . escapeshellarg($path), $output);

        return $output;
    }

    /**
     * One hash over the relative path and the content of every file of a bundle.
     */
    private function bundleHash(string $directory): string
    {
        $hashes = [];

        foreach (self::listFiles($directory) as $file) {
            $hashes[] = $file . ':' . hash_file('sha256', $directory . '/' . $file);
        }

        return hash('sha256', implode("\n", $hashes));
    }

    /**
     * @return list<string>
     */
    private static function listFiles(string $directory): array
    {
        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $entry) {
            if ($entry instanceof SplFileInfo && ($entry->isFile() || $entry->isLink())) {
                $files[] = substr($entry->getPathname(), \strlen($directory) + 1);
            }
        }

        sort($files);

        return $files;
    }

    private static function removeTree(string $path): void
    {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($path);
    }

    private static function root(): string
    {
        return \dirname(__DIR__, 2);
    }
}
