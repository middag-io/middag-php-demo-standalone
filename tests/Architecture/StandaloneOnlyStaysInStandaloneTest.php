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
 * The standalone-only tokens (Doctrine, PDO, SQLite, the console and
 * #[AsCommand], the standalone runtime, the session authenticator and
 * capability checker, a mail transport, Dotenv and the standalone_users table)
 * appear in no PHP file under domain/, shells/moodle/ or shells/wordpress/.
 * Each fixture under Fixtures/StandaloneOnly fails.
 *
 * @internal
 */
#[CoversNothing]
final class StandaloneOnlyStaysInStandaloneTest extends TestCase
{
    #[Test]
    public function noFileOutsideTheStandaloneShellHasIt(): void
    {
        $root = \dirname(__DIR__, 2);
        $files = PhpFacts::phpFiles(...array_map(static fn (string $folder): string => $root . '/' . $folder, StandaloneOnly::FOLDERS));
        self::assertNotSame([], $files, 'domain/ was read');

        $problems = [];
        foreach ($files as $relative => $path) {
            foreach (StandaloneOnly::tokenProblems(PhpFacts::of($path)) as $problem) {
                $problems[] = $relative . ' ' . $problem;
            }
        }

        self::assertSame([], $problems);
    }

    #[Test]
    public function theStandaloneShellHasIt(): void
    {
        // The check is not vacuous: the standalone shell, which owns this code, fails it.
        $problems = [];
        foreach (PhpFacts::phpFiles(\dirname(__DIR__, 2) . '/shells/standalone/src') as $path) {
            array_push($problems, ...StandaloneOnly::tokenProblems(PhpFacts::of($path)));
        }

        self::assertNotSame([], $problems);
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function fixturesFail(string $fixture, string $expected): void
    {
        $problems = StandaloneOnly::tokenProblems(PhpFacts::of(__DIR__ . '/Fixtures/StandaloneOnly/' . $fixture . '.php'));

        self::assertStringContainsString($expected, implode("\n", $problems), $fixture . ' must fail');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        yield 'Doctrine' => ['ReferencesDoctrine', 'references Doctrine'];

        yield 'PDO' => ['ReferencesPdo', 'references PDO'];

        yield 'PdoConnectionAdapter' => ['ReferencesPdoConnectionAdapter', 'references SQLite (Middag\Framework\Database\Adapter\PdoConnectionAdapter)'];

        yield 'Sqlite class' => ['ReferencesASqliteClass', 'references SQLite'];

        yield 'console' => ['ReferencesTheConsole', 'references the console'];

        yield 'AsCommand' => ['DeclaresAsCommand', 'declares #[AsCommand]'];

        yield 'runtime' => ['ReferencesTheRuntime', 'references the standalone runtime'];

        yield 'SessionAuthenticator' => ['ReferencesSessionAuthenticator', 'references the session security SessionAuthenticator'];

        yield 'SessionCapabilityChecker' => ['ReferencesSessionCapabilityChecker', 'references the session security SessionCapabilityChecker'];

        yield 'mail transport' => ['ImplementsAMailTransport', 'implements a mail transport'];

        yield 'Dotenv' => ['ReferencesDotenv', 'references Dotenv'];

        yield 'user table' => ['HoldsTheUserTable', 'holds the string standalone_users'];
    }

    #[Test]
    public function everyFixtureIsListed(): void
    {
        $listed = array_map(static fn (array $row): string => $row[0], iterator_to_array(self::fixtures(), false));
        $files = array_map(static fn (string $path): string => basename($path, '.php'), glob(__DIR__ . '/Fixtures/StandaloneOnly/*.php') ?: []);
        sort($listed);
        sort($files);

        self::assertSame($files, $listed);
    }
}
