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
 * Test-only drain of the E2E target contract (DEMO-004): runs the worker of
 * the composition over the async transport until a round finds nothing to
 * handle, then returns. messenger:consume has no stop-when-idle option, so a
 * bounded console run would have to wait on the clock; the framework's
 * WorkerFactory runs the same Symfony worker with StopWorkerWhenIdleListener.
 * It lives under e2e/ and never ships in an artifact.
 *
 * Usage: DATABASE_URL=... php e2e/targets/standalone/drain-queue.php
 * DATABASE_URL must name the database of the server under test.
 */

use Middag\Framework\Bus\Worker\WorkerFactory;
use Middag\Framework\Bus\Worker\WorkerRunOptions;
use Middag\Framework\Bus\Worker\WorkerServices;
use Middag\Framework\Kernel\Container\TestServiceContainerPass;
use Middag\Framework\Runtime\StandaloneApp;

$root = dirname(__DIR__, 3);

require $root . '/vendor/autoload.php';

if (false === getenv('DATABASE_URL')) {
    fwrite(STDERR, "usage: DATABASE_URL=... php drain-queue.php\n");

    exit(2);
}

/** @var Closure(?string=): StandaloneApp $factory */
$factory = require $root . '/shells/standalone/app.php';
$container = $factory('test')->container();
$workers = $container->has(WorkerServices::FACTORY_ID)
    ? $container->get(WorkerServices::FACTORY_ID)
    : $container->get(TestServiceContainerPass::ID)->get(WorkerServices::FACTORY_ID);
assert($workers instanceof WorkerFactory);

$workers->run($workers->receivers('async'), new WorkerRunOptions(stopWhenIdle: true, sleepMicroseconds: 0));
