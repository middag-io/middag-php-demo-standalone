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
 * The password hasher, the password functions of PHP and of the hosts, a
 * password column and the standalone_users table appear in no PHP file under
 * domain/, shells/moodle/ or shells/wordpress/: only the standalone shell stores
 * or checks a password. Each fixture under Fixtures/PasswordHasher fails.
 *
 * @internal
 */
#[CoversNothing]
final class PasswordHasherOnlyInStandaloneTest extends TestCase
{
    #[Test]
    public function noFileOutsideTheStandaloneShellHasIt(): void
    {
        $root = \dirname(__DIR__, 2);
        $files = PhpFacts::phpFiles(...array_map(static fn (string $folder): string => $root . '/' . $folder, StandaloneOnly::FOLDERS));
        self::assertNotSame([], $files, 'domain/ was read');

        $problems = [];
        foreach ($files as $relative => $path) {
            foreach (StandaloneOnly::passwordProblems(PhpFacts::of($path)) as $problem) {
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
            array_push($problems, ...StandaloneOnly::passwordProblems(PhpFacts::of($path)));
        }

        self::assertNotSame([], $problems);
    }

    #[Test]
    #[DataProvider('fixtures')]
    public function fixturesFail(string $fixture, string $expected): void
    {
        $problems = StandaloneOnly::passwordProblems(PhpFacts::of(__DIR__ . '/Fixtures/PasswordHasher/' . $fixture . '.php'));

        self::assertStringContainsString($expected, implode("\n", $problems), $fixture . ' must fail');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtures(): iterable
    {
        yield 'hasher import' => ['ImportsTheHasher', 'references the password hasher Symfony\Component\PasswordHasher\PasswordHasherInterface'];

        yield 'hasher inline' => ['NamesTheHasherInline', 'references the password hasher Symfony\Component\PasswordHasher\Hasher\NativePasswordHasher'];

        foreach (['password_hash', 'password_verify', 'password_needs_rehash', 'password_get_info', 'crypt', 'sodium_crypto_pwhash_str', 'wp_hash_password', 'wp_check_password', 'wp_set_password', 'hash_internal_user_password', 'validate_internal_user_password', 'update_internal_user_password'] as $function) {
            yield $function => ['Calls' . str_replace('_', '', ucwords($function, '_')), 'calls the password function ' . $function . '()'];
        }

        yield 'password column' => ['DeclaresAPasswordColumn', 'declares a password column'];

        yield 'password_hash column' => ['DeclaresAPasswordHashColumn', 'declares a password column'];

        yield 'user table' => ['HoldsTheUserTable', 'holds the string standalone_users'];

        yield 'user table in upper case' => ['HoldsTheUserTableInUpperCase', 'holds the string standalone_users'];

        yield 'passwd column' => ['DeclaresAPasswdColumn', 'declares a password column'];

        yield 'callable string' => ['NamesAPasswordFunctionAsACallable', 'names the password function password_hash in a string'];

        yield 'name built at runtime' => ['BuildsAPasswordFunctionName', 'names the password function password_ in a string'];

        yield 'reflection target' => ['ReflectsOnAPasswordFunction', 'names the password function crypt in a string'];
    }

    #[Test]
    public function everyFixtureIsListed(): void
    {
        $listed = array_map(static fn (array $row): string => $row[0], iterator_to_array(self::fixtures(), false));
        $files = array_map(static fn (string $path): string => basename($path, '.php'), glob(__DIR__ . '/Fixtures/PasswordHasher/*.php') ?: []);
        sort($listed);
        sort($files);

        self::assertSame($files, $listed);
    }
}
