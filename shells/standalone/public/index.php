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

use Middag\Framework\Runtime\StandaloneApp;
use Symfony\Component\HttpFoundation\Request;

// Under the built-in server (`php -S … public/index.php`), serve an existing
// static file (the React bundle under /build) directly.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if ($path !== '/' && is_file(__DIR__ . $path)) {
        return false;
    }
}

// The artifact carries its own vendor/ and must not reach outside itself; only
// the working tree (this folder is shells/standalone of the repository) uses
// the root vendor/.
$middagShell = dirname(__DIR__);
$middagRoot = dirname($middagShell, 2);
if (is_file($middagShell . '/vendor/autoload.php')) {
    require $middagShell . '/vendor/autoload.php';
} elseif (realpath($middagRoot . '/shells/standalone') === realpath($middagShell) && is_file($middagRoot . '/vendor/autoload.php')) {
    require $middagRoot . '/vendor/autoload.php';
} else {
    fwrite(STDERR, 'vendor/autoload.php is missing: run composer install in ' . $middagShell . PHP_EOL);

    exit(1);
}
unset($middagShell, $middagRoot);

/** @var Closure(): StandaloneApp $app */
$app = require __DIR__ . '/../app.php';
$app->__invoke()->run(Request::createFromGlobals());
