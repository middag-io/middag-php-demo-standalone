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

namespace Middag\Demo\Helpdesk\Tests\Architecture;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every shell folder holds exactly the classes and class-less PHP files of its
 * closed tables in DEMO-002, read from the decision record itself; each row has
 * a valid reason, "Calls" and "Shipped"; every class sits under the namespace of
 * its folder; no shell declares an anonymous class; each shell has one module
 * and each host shell one plugin Kernel; every host callback the shell
 * declares or registers is a row of its callbacks table, with the kind "user"
 * or "system". The fixture shells under Fixtures/Shell each make one check fail.
 *
 * @internal
 */
#[CoversNothing]
final class ShellClassesDeclaredTest extends TestCase
{
    #[Test]
    public function everyShellClassHasARow(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertNotSame([], ShellTable::classRows($this->record(), $target), 'the DEMO-002 ' . $target . ' table was read');
            self::assertSame([], ShellTable::classesWithoutRow($shell, $this->record(), $target));
        }
    }

    #[Test]
    public function everyRowHasAClass(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertSame([], ShellTable::rowsWithoutClass($shell, $this->record(), $target));
        }
    }

    #[Test]
    public function everyRowHasAReason(): void
    {
        foreach (array_keys($this->shells()) as $target) {
            self::assertSame([], ShellTable::invalidRows($this->record(), $target));
        }
    }

    #[Test]
    public function phpFilesWithoutAClassAreListed(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertNotSame([], ShellTable::fileRows($this->record(), $target), 'the DEMO-002 ' . $target . ' file table was read');
            self::assertSame([], ShellTable::classlessFilesNotListed($shell, $this->record(), $target));
        }
    }

    #[Test]
    public function namespaceMatchesTheFolder(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertSame([], ShellTable::foreignNamespaces($shell, $target));
        }
    }

    #[Test]
    public function noAnonymousClass(): void
    {
        foreach ($this->shells() as $shell) {
            self::assertSame([], ShellTable::anonymousClasses($shell));
        }
    }

    #[Test]
    public function oneModulePerShellAndOneKernelPerHost(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertCount(1, ShellTable::modules($shell), 'shells/' . $target . ' has exactly one module');
            self::assertCount($target === 'standalone' ? 0 : 1, ShellTable::pluginKernels($shell), 'shells/' . $target . ' has the plugin Kernels of its target');
        }

        self::assertSame([], ShellTable::pluginKernels(__DIR__ . '/Fixtures/Shell/HostWithoutKernel/moodle'), 'the fixture host shell has no plugin Kernel');
        self::assertCount(1, ShellTable::modules(__DIR__ . '/Fixtures/Shell/HostWithoutKernel/moodle'));
    }

    #[Test]
    public function callbackKindIsStated(): void
    {
        foreach (array_keys($this->shells()) as $target) {
            if ($target !== 'standalone') {
                self::assertNotSame([], ShellTable::callbackRows($this->record(), $target), 'the DEMO-002 ' . $target . ' callbacks table was read');
            }
            self::assertSame([], ShellTable::invalidCallbackKinds($this->record(), $target));
        }

        $fixture = (string) file_get_contents(__DIR__ . '/Fixtures/Shell/UnlistedCallback/table.md');
        self::assertSame(['`local_fixture_before_footer()` has the kind "sometimes", not "user" or "system"'], ShellTable::invalidCallbackKinds($fixture, 'moodle'));
    }

    #[Test]
    public function hostCallbacksAreListed(): void
    {
        foreach ($this->shells() as $target => $shell) {
            self::assertSame([], ShellTable::unlistedCallbacks($shell, $this->record(), $target));
        }

        $directory = __DIR__ . '/Fixtures/Shell/UnlistedCallback';
        self::assertSame(
            ['lib.php: the callback local_fixture_extend_navigation() has no row'],
            ShellTable::unlistedCallbacks($directory . '/moodle', (string) file_get_contents($directory . '/table.md'), 'moodle'),
        );
    }

    #[Test]
    #[DataProvider('fixtureShells')]
    public function fixturesFail(string $fixture, string $expected): void
    {
        $directory = __DIR__ . '/Fixtures/Shell/' . $fixture;
        $record = (string) file_get_contents($directory . '/table.md');
        $shell = $directory . '/standalone';
        $problems = [
            ...ShellTable::classesWithoutRow($shell, $record, 'standalone'),
            ...ShellTable::rowsWithoutClass($shell, $record, 'standalone'),
            ...ShellTable::invalidRows($record, 'standalone'),
            ...ShellTable::classlessFilesNotListed($shell, $record, 'standalone'),
            ...ShellTable::foreignNamespaces($shell, 'standalone'),
            ...ShellTable::anonymousClasses($shell),
        ];

        if (\count(ShellTable::modules($shell)) !== 1) {
            $problems[] = 'the shell has not exactly one module';
        }

        self::assertNotSame([], $problems, $fixture . ' must fail');
        self::assertStringContainsString($expected, implode("\n", $problems));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtureShells(): iterable
    {
        yield 'undeclared class' => ['UndeclaredClass', 'Shell\Standalone\Extra has no row'];

        yield 'row without a reason' => ['RowWithoutReason', 'Shell\Standalone\Thing has no valid host reason'];

        yield 'foreign namespace' => ['ForeignNamespace', 'Shell\Moodle\Thing sits in shells/standalone under the namespace of moodle'];

        yield 'anonymous class' => ['AnonymousClass', 'src/Thing.php declares an anonymous class'];

        yield 'class-less file without a row' => ['UnlistedClasslessFile', 'bin/tool.php declares no class and has no row'];

        yield 'two modules' => ['TwoModules', 'not exactly one module'];
    }

    /**
     * @return array<string, string> target => shell folder, for every shell folder that exists
     */
    private function shells(): array
    {
        $shells = [];

        foreach (array_keys(ShellTable::TARGETS) as $target) {
            if (is_dir(\dirname(__DIR__, 2) . '/shells/' . $target)) {
                $shells[$target] = \dirname(__DIR__, 2) . '/shells/' . $target;
            }
        }

        self::assertNotSame([], $shells);

        return $shells;
    }

    private function record(): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 2) . '/docs/decisions/DEMO-002-shell-boundary.md');
    }
}
