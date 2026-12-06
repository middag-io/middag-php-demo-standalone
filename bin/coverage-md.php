<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * Writes COVERAGE.md from coverage/manifest.php and the `@api` inventory of the
 * installed middag-io/framework and middag-io/ui (composer coverage:md).
 */

use Composer\InstalledVersions;
use Middag\Demo\Helpdesk\Tests\Coverage\ApiInventory;
use Middag\Demo\Helpdesk\Tests\Coverage\CoverageReport;

$projectRoot = dirname(__DIR__);
require $projectRoot . '/vendor/autoload.php';

$versions = [];
foreach (array_keys(ApiInventory::LIBRARIES) as $lib) {
    $versions[$lib] = (string) InstalledVersions::getPrettyVersion('middag-io/' . $lib);
}

$markdown = CoverageReport::render(
    require $projectRoot . '/shells/standalone/coverage/manifest.php',
    ApiInventory::scan($projectRoot),
    $versions,
);

file_put_contents($projectRoot . '/COVERAGE.md', $markdown);
fwrite(STDOUT, "COVERAGE.md written.\n");
