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

// The test composition runs without debug, so its compiled container is
// trusted until cleared: clear it once per run, so a changed class is compiled.
$cache = __DIR__ . '/../shells/standalone/var/cache/test';

if (is_dir($cache)) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
}

require __DIR__ . '/../vendor/autoload.php';

// The seeded logins read their password from DEMO_USER_PASSWORD; no password
// is a constant, so the suite generates one per run unless the caller set it.
if (!is_string(getenv('DEMO_USER_PASSWORD')) || getenv('DEMO_USER_PASSWORD') === '') {
    $password = bin2hex(random_bytes(12));
    putenv('DEMO_USER_PASSWORD=' . $password);
    $_ENV['DEMO_USER_PASSWORD'] = $_SERVER['DEMO_USER_PASSWORD'] = $password;
}
