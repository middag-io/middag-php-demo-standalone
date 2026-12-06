<?php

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

// The artifact carries its own vendor/; the working tree uses the root one.
require is_file(__DIR__ . '/../vendor/autoload.php') ? __DIR__ . '/../vendor/autoload.php' : dirname(__DIR__, 3) . '/vendor/autoload.php';

/** @var Closure(): StandaloneApp $app */
$app = require __DIR__ . '/../app.php';
$app->__invoke()->run(Request::createFromGlobals());
