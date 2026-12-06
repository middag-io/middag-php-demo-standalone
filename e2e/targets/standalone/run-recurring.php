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

/*
 * Test-only trigger of the E2E target contract (DEMO-004): runs one recurring
 * command of the domain now, the way a host task system runs it on a firing.
 * The scheduler transport of the composition fires on the clock, so the suite
 * cannot use it without waiting. This script checks that the class carries
 * #[RecurringCommand], builds the command from an empty payload and dispatches
 * it on the bus of the composition, as the Moodle scheduled task and the
 * Action Scheduler action do. It lives under e2e/ and never ships in an
 * artifact.
 *
 * Usage: DATABASE_URL=... php e2e/targets/standalone/run-recurring.php <command class>
 * DATABASE_URL must name the database of the server under test.
 */

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Runtime\StandaloneApp;
use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

$root = dirname(__DIR__, 3);

require $root . '/vendor/autoload.php';

$class = $argv[1] ?? '';
if ('' === $class || false === getenv('DATABASE_URL')) {
    fwrite(STDERR, "usage: DATABASE_URL=... php run-recurring.php <command class>\n");

    exit(2);
}

if (!class_exists($class) || [] === (new ReflectionClass($class))->getAttributes(RecurringCommand::class)) {
    fwrite(STDERR, sprintf("%s is not a #[RecurringCommand] class\n", $class));

    exit(1);
}

/** @var Closure(?string=): StandaloneApp $factory */
$factory = require $root . '/shells/standalone/app.php';
// The test environment exposes the private services through the test locator.
$locator = $factory('test')->container()->get(TestServiceContainerPass::ID);
assert($locator instanceof ContainerInterface);
$bus = $locator->get(MessageBusInterface::class);
assert($bus instanceof MessageBusInterface);

$bus->dispatch($class::fromPayload([]));
fwrite(STDOUT, $class . PHP_EOL);
