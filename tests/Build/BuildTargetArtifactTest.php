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
use Middag\Demo\Helpdesk\Tests\Architecture\PhpFacts;
use Middag\Demo\Helpdesk\Tests\Architecture\ShellTable;
use Middag\Demo\Helpdesk\Tests\Architecture\StandaloneOnly;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The artifacts `bin/build-target` makes (DEMO-001, "Loading the domain without
 * a copy"), for the three targets: `domain/` byte for byte minus
 * `domain/Seed/`, a no-dev `vendor/`, no local file, no file DEMO-002 marks
 * "Shipped: no"; the host artifacts hold no standalone-only package, password
 * code or table; the ui bundle holds no absolute asset path and a bundle that
 * does fails the build; two builds give the same `installed.json`; a missing
 * or stale lock fails the build. The ui bundle is a stand-in directory.
 *
 * @internal
 */
#[CoversNothing]
#[Group('build')]
final class BuildTargetArtifactTest extends TestCase
{
    /** The plugin folder of each target ('' for the standalone app root). */
    private const array FOLDER = ['standalone' => '', 'moodle' => 'middaghelpdesk', 'wordpress' => 'middag-helpdesk'];

    /** Where each target puts the ui bundle. */
    private const array BUNDLE = ['standalone' => 'public/build', 'moodle' => 'ui/dist', 'wordpress' => 'ui/dist'];

    /** The test seeder of each target that must stay out of its artifact. */
    private const array TEST_SEEDER = ['standalone' => 'src/Seed/UserSeeder.php', 'moodle' => 'cli/seed.php', 'wordpress' => 'dev/seed-users.php'];

    /** An absolute asset path in a bundle: a quote or `(` (`url(`) before `/build/`, `/local/` or `/wp-content/`. */
    private const string ABSOLUTE_PATH = '#["\'`(]/(build|local|wp-content)/#';

    private static string $work = '';

    private static string $artifact = '';

    /** @var array<string, string> target => artifact directory */
    private static array $artifacts = [];

    /** @var array<string, list<string>> target => the files of the artifact right after the build, before anything runs in it */
    private static array $filesOf = [];

    /** @var list<string> the files of the standalone artifact right after the build */
    private static array $files = [];

    public static function setUpBeforeClass(): void
    {
        self::$work = sys_get_temp_dir() . '/demo-build-' . bin2hex(random_bytes(4));
        mkdir(self::$work . '/ui', 0o755, true);
        file_put_contents(self::$work . '/ui/app.js', "console.log('ui');\n");

        foreach (self::FOLDER as $target => $folder) {
            $out = self::$work . '/' . $target . ($folder === '' ? '' : '/' . $folder);
            [$status, $output] = self::build(self::root(), $out, $target === 'standalone' ? [] : ['--no-zip'], $target);
            self::assertSame(0, $status, $output);

            self::$artifacts[$target] = $out;
            self::$filesOf[$target] = self::listFiles($out);
        }

        self::$artifact = self::$artifacts['standalone'];
        self::$files = self::$filesOf['standalone'];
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
    public function moodle(): void
    {
        foreach (['version.php', 'lib.php', 'index.php', 'db/install.xml', 'src/Kernel.php', 'domain/HelpdeskModule.php', 'ui/dist/app.js', 'vendor/autoload.php', 'LICENSE', 'NOTICE'] as $file) {
            self::assertContains($file, self::$filesOf['moodle']);
        }
    }

    #[Test]
    public function wordpress(): void
    {
        foreach (['middag-helpdesk.php', 'uninstall.php', 'readme.txt', 'src/Kernel.php', 'domain/HelpdeskModule.php', 'ui/dist/app.js', 'vendor/autoload.php', 'LICENSE', 'NOTICE'] as $file) {
            self::assertContains($file, self::$filesOf['wordpress']);
        }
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
        ksort($expected);
        self::assertNotSame([], $expected);

        foreach (self::$artifacts as $target => $artifact) {
            $actual = [];
            foreach (self::$filesOf[$target] as $file) {
                if (str_starts_with($file, 'domain/')) {
                    $actual[$file] = hash_file('sha256', $artifact . '/' . $file);
                }
            }

            ksort($actual);
            self::assertSame($expected, $actual, $target);
        }
    }

    #[Test]
    public function noDevPackages(): void
    {
        foreach (self::$artifacts as $target => $artifact) {
            $installed = json_decode((string) file_get_contents($artifact . '/vendor/composer/installed.json'), true);
            self::assertIsArray($installed, $target);
            self::assertFalse($installed['dev'], $target);
            self::assertSame([], $installed['dev-package-names'], $target);

            foreach (['phpunit/phpunit', 'filp/whoops'] as $package) {
                self::assertDirectoryDoesNotExist($artifact . '/vendor/' . $package, $target);
            }

            // symfony/var-dumper ships only as a runtime requirement of symfony/error-handler.
            $requiredBy = array_keys(array_filter(
                array_column($installed['packages'], 'require', 'name'),
                static fn (mixed $require): bool => \is_array($require) && \array_key_exists('symfony/var-dumper', $require),
            ));
            self::assertTrue(!is_dir($artifact . '/vendor/symfony/var-dumper') || $requiredBy !== [], $target . ': symfony/var-dumper is shipped only when a runtime package requires it');
            self::assertNotContains('symfony/var-dumper', array_keys($this->directRequirements($target)), $target . ': symfony/var-dumper is never a direct dependency');
        }
    }

    #[Test]
    public function noLocalFiles(): void
    {
        foreach (self::$artifacts as $target => $artifact) {
            $refused = array_values(array_filter(
                self::$filesOf[$target],
                static fn (string $file): bool => preg_match('#(^|/)\.env[^/]*$#', $file) === 1
                    || str_starts_with($file, 'var/')
                    || str_starts_with($file, 'vendor/bin/')
                    || str_starts_with($file, 'tests/')
                    || basename($file) === 'auth.json'
                    || str_ends_with($file, '.sqlite'),
            ));

            self::assertSame([], $refused, $target);
            self::assertDirectoryDoesNotExist($artifact . '/vendor/bin', $target);

            $links = [];
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($artifact, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
                if ($entry instanceof SplFileInfo && $entry->isLink()) {
                    $links[] = $entry->getPathname();
                }
            }

            self::assertSame([], $links, $target);
        }
    }

    #[Test]
    public function seedersAreNotShipped(): void
    {
        $record = (string) file_get_contents(self::root() . '/docs/decisions/DEMO-002-shell-boundary.md');

        foreach (self::$artifacts as $target => $artifact) {
            $classes = ShellTable::declaredClasses(self::root() . '/shells/' . $target);
            $notShipped = [];

            foreach (ShellTable::classRows($record, $target) as $class => $row) {
                if ($row['shipped'] === 'no') {
                    $notShipped[] = $classes[$class] ?? $class . ' (no file)';
                }
            }

            foreach (ShellTable::fileRows($record, $target) as $file => $row) {
                if ($row['shipped'] === 'no') {
                    $notShipped[] = $file;
                }
            }

            self::assertContains(self::TEST_SEEDER[$target], $notShipped, $target);
            self::assertSame([], array_values(array_intersect($notShipped, self::$filesOf[$target])), $target);
            self::assertSame([], array_values(array_filter(self::$filesOf[$target], static fn (string $file): bool => str_starts_with($file, 'domain/Seed/'))), $target);
        }
    }

    #[Test]
    public function hostArtifactsHoldNoStandaloneOnlyPackage(): void
    {
        foreach (['moodle', 'wordpress'] as $target) {
            $artifact = self::$artifacts[$target];
            $installed = json_decode((string) file_get_contents($artifact . '/vendor/composer/installed.json'), true);
            self::assertIsArray($installed, $target);
            self::assertNotContains('doctrine/dbal', array_column($installed['packages'], 'name'), $target);
            self::assertDirectoryDoesNotExist($artifact . '/vendor/doctrine/dbal', $target);

            $problems = [];
            foreach (self::$filesOf[$target] as $file) {
                if (str_starts_with($file, 'vendor/') || !str_ends_with($file, '.php')) {
                    continue;
                }

                foreach (StandaloneOnly::passwordProblems(PhpFacts::of($artifact . '/' . $file)) as $problem) {
                    $problems[] = $file . ' ' . $problem;
                }
            }

            self::assertSame([], $problems, $target . ': no shipped file calls the password hasher or names the standalone_users table');
        }
    }

    #[Test]
    public function uiBundleHasNoAbsolutePath(): void
    {
        foreach (self::$artifacts as $target => $artifact) {
            $bundle = $artifact . '/' . self::BUNDLE[$target];
            self::assertNotSame([], self::listFiles($bundle), $target);

            foreach (self::listFiles($bundle) as $file) {
                self::assertDoesNotMatchRegularExpression(self::ABSOLUTE_PATH, (string) file_get_contents($bundle . '/' . $file), $target . ': ' . $file);
            }
        }

        // A bundle with an absolute asset path fails the build.
        $ui = self::$work . '/absolute-ui';
        mkdir($ui . '/assets', 0o755, true);
        file_put_contents($ui . '/app.js', "import('/build/chunk.js');\n");
        file_put_contents($ui . '/assets/style.css', "body { background: url(/wp-content/x.png); }\n");
        file_put_contents($ui . '/assets/ok.js', "export const path = 'ui/dist/x.js';\n");

        [$status, $output] = self::build(self::root(), self::$work . '/absolute/middaghelpdesk', ['--no-zip'], 'moodle', $ui);
        self::assertNotSame(0, $status, 'a bundle with an absolute path fails the build');
        self::assertStringContainsString('the ui bundle holds absolute asset paths: app.js, assets/style.css', $output);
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
        $bundles = [];
        foreach (self::$artifacts as $target => $artifact) {
            self::assertNotSame([], self::listFiles($artifact . '/' . self::BUNDLE[$target]), $target);
            $bundles[$target] = $this->bundleHash($artifact . '/' . self::BUNDLE[$target]);
        }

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
    private static function build(string $root, string $out, array $options = [], string $target = 'standalone', ?string $ui = null): array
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
     * @return array<string, string> the requirements of the shell's composer.json of a target
     */
    private function directRequirements(string $target): array
    {
        $manifest = json_decode((string) file_get_contents(self::root() . '/shells/' . $target . '/composer.json'), true);
        self::assertIsArray($manifest);

        return $manifest['require'] ?? [];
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
