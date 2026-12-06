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

use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The standalone-only code of DEMO-002 ("Standalone-only code"): what may
 * appear only under shells/standalone/. Each check returns the problems of
 * one file, so the same code runs over domain/ and the host shells and over
 * the fixtures.
 */
final class StandaloneOnly
{
    /** The folders that must hold no standalone-only code. */
    public const array FOLDERS = ['domain', 'shells/moodle', 'shells/wordpress'];

    /** Password functions of PHP and of the hosts. */
    private const array PASSWORD_FUNCTIONS = [
        'password_hash', 'password_verify', 'password_needs_rehash', 'password_get_info', 'crypt',
        'wp_hash_password', 'wp_check_password', 'wp_set_password',
        'hash_internal_user_password', 'validate_internal_user_password', 'update_internal_user_password',
    ];

    /**
     * @return list<string> the password hasher, a password function, a password column or the standalone user table
     */
    public static function passwordProblems(PhpFacts $facts): array
    {
        $problems = [];

        foreach ($facts->names as $name) {
            if (str_starts_with($name, 'Symfony\Component\PasswordHasher\\')) {
                $problems[] = 'references the password hasher ' . $name;
            }
        }

        foreach ($facts->calls as $call) {
            if (\in_array($call, self::PASSWORD_FUNCTIONS, true) || str_starts_with($call, 'sodium_crypto_pwhash')) {
                $problems[] = 'calls the password function ' . $call . '()';
            }
        }

        // A password function named in a string: a callable string, a
        // reflection target or the start of a name built at runtime.
        foreach ($facts->strings as $string) {
            $lower = strtolower(trim($string, '\ '));
            if (\in_array($lower, self::PASSWORD_FUNCTIONS, true) || str_starts_with($lower, 'sodium_crypto_pwhash') || str_starts_with($lower, 'password_')) {
                $problems[] = 'names the password function ' . $lower . ' in a string';
            }
        }

        foreach ($facts->attributes as $attribute) {
            if (PhpFacts::shortName($attribute['name']) === 'Column' && array_intersect(array_map(strtolower(...), $attribute['strings']), ['password', 'password_hash', 'passwd']) !== []) {
                $problems[] = 'declares a password column';
            }
        }

        return [...$problems, ...self::userTable($facts)];
    }

    /**
     * @return list<string> a standalone-only token: Doctrine, PDO, SQLite, the console, the runtime, the session security, a mail transport, Dotenv, the user table
     */
    public static function tokenProblems(PhpFacts $facts): array
    {
        $problems = [];
        $prefixes = [
            'Doctrine\\' => 'Doctrine',
            'PDO\\' => 'PDO',
            'Symfony\Component\Console\\' => 'the console',
            'Middag\Framework\Runtime\\' => 'the standalone runtime',
            'Symfony\Component\Dotenv\\' => 'Dotenv',
        ];

        foreach ($facts->names as $name) {
            $short = PhpFacts::shortName($name);

            foreach ($prefixes as $prefix => $what) {
                if (str_starts_with($name, $prefix)) {
                    $problems[] = 'references ' . $what . ' (' . $name . ')';
                }
            }

            if ($name === 'PDO') {
                $problems[] = 'references PDO (PDO)';
            }

            if ($short === 'PdoConnectionAdapter' || str_starts_with($short, 'Sqlite')) {
                $problems[] = 'references SQLite (' . $name . ')';
            }

            if ($short === 'AsCommand') {
                $problems[] = 'declares #[AsCommand]';
            }

            if (\in_array($short, ['SessionAuthenticator', 'SessionCapabilityChecker'], true)) {
                $problems[] = 'references the session security ' . $short;
            }
        }

        if (\in_array(TransportInterface::class, $facts->implements, true)) {
            $problems[] = 'implements a mail transport';
        }

        return array_values(array_unique([...$problems, ...self::userTable($facts)]));
    }

    /**
     * @return list<string>
     */
    private static function userTable(PhpFacts $facts): array
    {
        foreach ($facts->strings as $string) {
            if (str_contains(strtolower($string), 'standalone_users')) {
                return ['holds the string standalone_users'];
            }
        }

        return [];
    }
}
