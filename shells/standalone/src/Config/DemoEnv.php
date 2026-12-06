<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Config;

use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\Dotenv\Dotenv;

/**
 * The standalone process configuration: the process environment plus the
 * `.env` files, read the way Symfony reads them (`.env`, `.env.local`,
 * `.env.<APP_ENV>`, `.env.<APP_ENV>.local`; the process wins over the files).
 * Only the app that owns the process has these; a host has
 * `ConfigResolverInterface`.
 */
#[Exclude]
final class DemoEnv
{
    private function __construct() {}

    /**
     * Load the `.env` files of the shell root once per process. Without a
     * `.env` file only the process environment counts.
     */
    public static function load(string $root): void
    {
        if (!is_file($root . '/.env') && !is_file($root . '/.env.dist')) {
            return;
        }

        (new Dotenv())->usePutenv(false)->loadEnv($root . '/.env', 'APP_ENV', 'dev', ['test']);
    }

    public static function get(string $name, ?string $default = null): ?string
    {
        foreach ([$_ENV[$name] ?? null, $_SERVER[$name] ?? null] as $value) {
            if (\is_string($value) && $value !== '') {
                return $value;
            }
        }

        $value = getenv($name);

        return \is_string($value) && $value !== '' ? $value : $default;
    }

    public static function flag(string $name): bool
    {
        return \in_array(strtolower((string) self::get($name, '0')), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * A comma-separated list, empty entries dropped.
     *
     * @return list<string>
     */
    public static function list(string $name): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) self::get($name, ''))), static fn (string $item): bool => $item !== ''));
    }
}
