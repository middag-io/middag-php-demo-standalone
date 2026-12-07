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

use Composer\InstalledVersions;
use Middag\Demo\Helpdesk\Tests\Coverage\ApiInventory;
use Middag\Demo\Helpdesk\Tests\Coverage\LibraryTestIndex;

$projectRoot = dirname(__DIR__);

require $projectRoot . '/vendor/autoload.php';

$options = getopt('', ['checkout:', 'json']);
$checkouts = [];

foreach ((array) ($options['checkout'] ?? []) as $pair) {
    [$lib, $path] = array_pad(explode('=', (string) $pair, 2), 2, '');

    if (!isset(ApiInventory::LIBRARIES[$lib]) || $path === '') {
        fwrite(STDERR, sprintf("Invalid --checkout \"%s\": expected <%s>=/path.\n", $pair, implode('|', array_keys(ApiInventory::LIBRARIES))));

        exit(2);
    }

    $checkouts[$lib] = $path;
}

if ($checkouts === []) {
    fwrite(STDERR, "Give at least one --checkout=<lib>=/path.\n");

    exit(2);
}

/** @var array<string, array<string, mixed>> $api */
$api = (require $projectRoot . '/shells/standalone/coverage/manifest.php')['api'];
$report = [];

foreach ($checkouts as $lib => $path) {
    $root = ApiInventory::LIBRARIES[$lib];
    $index = new LibraryTestIndex($path, $root);
    $rows = [];

    foreach ($api as $symbol => $entry) {
        if (($entry['status'] ?? null) !== 'gap' || !str_starts_with($symbol, $root)) {
            continue;
        }

        $files = $index->filesReferencing($symbol);
        $rows[] = [
            'symbol' => substr($symbol, strlen($root)),
            'area' => ApiInventory::area($symbol, $root),
            'tested_in_library' => $files !== [],
            'files' => $files,
        ];
    }

    $head = trim((string) shell_exec('git -C ' . escapeshellarg($path) . ' rev-parse --short HEAD 2>/dev/null'));
    $report[$lib] = [
        'installed' => (string) InstalledVersions::getPrettyVersion('middag-io/' . $lib),
        'checkout' => $path,
        'checkout_head' => $head,
        'test_files' => $index->fileCount(),
        'gaps' => count($rows),
        'tested_in_library' => count(array_filter($rows, static fn (array $row): bool => $row['tested_in_library'])),
        'rows' => $rows,
    ];
}

if (isset($options['json'])) {
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");

    exit(0);
}

$out = ["# Coverage gaps against the libraries' own tests", ''];
$out[] = 'Each `gap` of COVERAGE.md, with the test files of the library that name it. A file that names a symbol does not prove its behaviour; read it before closing the gap. A symbol with no file is work for the library, never a reason to drop `@api`.';
$out[] = '';

foreach ($report as $lib => $facts) {
    $out[] = sprintf('## `middag-io/%s`', $lib);
    $out[] = '';
    $out[] = sprintf('Installed %s; checkout `%s` at `%s`, %d test files. %d gaps: %d named by a library test, %d with none.', $facts['installed'], $facts['checkout'], $facts['checkout_head'] !== '' ? $facts['checkout_head'] : '?', $facts['test_files'], $facts['gaps'], $facts['tested_in_library'], $facts['gaps'] - $facts['tested_in_library']);
    $out[] = '';
    $out[] = '| Symbol | Area | Library tests |';
    $out[] = '|---|---|---|';

    foreach ($facts['rows'] as $row) {
        $files = $row['files'];
        $cell = $files === [] ? '**none**' : implode('<br>', array_map(static fn (string $file): string => '`' . $file . '`', array_slice($files, 0, 3))) . (count($files) > 3 ? sprintf('<br>+%d more', count($files) - 3) : '');
        $out[] = sprintf('| `%s` | %s | %s |', $row['symbol'], $row['area'], $cell);
    }

    $out[] = '';
}

fwrite(STDOUT, implode("\n", $out));
