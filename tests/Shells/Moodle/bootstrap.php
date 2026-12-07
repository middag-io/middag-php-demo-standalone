<?php

// SPDX-License-Identifier: GPL-3.0-or-later
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

$moodle = getenv('MIDDAG_MOODLE_ROOT');

if (!is_string($moodle) || $moodle === '' || !is_file($moodle . '/config.php')) {
    fwrite(STDERR, "Set MIDDAG_MOODLE_ROOT to the dirroot of a Moodle site whose PHPUnit environment is initialised.\n");

    exit(1);
}

// Moodle 5.1+ keeps lib/ under public/.
require is_file($moodle . '/lib/phpunit/bootstrap.php') ? $moodle . '/lib/phpunit/bootstrap.php' : $moodle . '/public/lib/phpunit/bootstrap.php';

// The installed plugin's dependencies and classes, as its lib.php loads them.
$plugin = (is_dir($moodle . '/public') ? $moodle . '/public' : $moodle) . '/local/middaghelpdesk';

if (!is_file($plugin . '/vendor/autoload.php')) {
    fwrite(STDERR, $plugin . " is not an installed build of the plugin (bin/build-target moodle).\n");

    exit(1);
}

require_once $plugin . '/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Middag\Demo\Helpdesk\Tests\Shells\Moodle\\';

    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});
