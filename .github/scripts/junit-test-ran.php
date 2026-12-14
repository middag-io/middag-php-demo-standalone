<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/*
 * Usage: php junit-test-ran.php <junit.xml> <test method>
 *
 * Fails unless the PHPUnit JUnit log holds the test method exactly once, with
 * no skipped, failure or error element, and the log as a whole skipped
 * nothing; prints the assertions the test made. A CI job that must run a test
 * which skips locally reads its log with this, so a skip cannot pass as green.
 */

[, $log, $method] = $argv + [null, '', ''];

if ($log === '' || $method === '') {
    fwrite(STDERR, "usage: junit-test-ran.php <junit.xml> <test method>\n");

    exit(2);
}

$xml = @simplexml_load_file($log);

if ($xml === false) {
    fwrite(STDERR, $log . " is not a readable JUnit log\n");

    exit(1);
}

$cases = array_values(array_filter(
    $xml->xpath('//testcase') ?: [],
    static fn (SimpleXMLElement $case): bool => (string) $case['name'] === $method,
));

if (count($cases) !== 1) {
    fwrite(STDERR, sprintf("%s appears %d times in the JUnit log; expected once\n", $method, count($cases)));

    exit(1);
}

$case = $cases[0];

foreach (['skipped', 'failure', 'error'] as $outcome) {
    if (isset($case->{$outcome})) {
        fwrite(STDERR, sprintf("%s did not pass: %s\n", $method, $outcome));

        exit(1);
    }
}

$skipped = array_sum(array_map(static fn (SimpleXMLElement $suite): int => (int) $suite['skipped'], $xml->xpath('/testsuites/testsuite') ?: []));

if ($skipped !== 0) {
    fwrite(STDERR, sprintf("the run skipped %d test(s)\n", $skipped));

    exit(1);
}

printf("%s ran and passed: %d assertions in %ss\n", $method, (int) $case['assertions'], (string) $case['time']);
