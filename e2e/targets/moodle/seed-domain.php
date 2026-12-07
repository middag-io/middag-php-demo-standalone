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
 * Test-only seed of the E2E target contract (DEMO-004) on Moodle: the help
 * desk's sample data (agents, customers, SLA policies, tickets) through the
 * domain seeder, on the connection the plugin's kernel binds. The seeder lives
 * in domain/Seed/, which no artifact ships, so this script loads it from the
 * working tree. It lives under e2e/ and never ships in an artifact. The users
 * come from shells/moodle/cli/seed.php.
 *
 * Usage: php e2e/targets/moodle/seed-domain.php /path/to/moodle/config.php
 */

use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;
use Middag\Demo\Helpdesk\Shell\Moodle\Kernel;

define('CLI_SCRIPT', true);

require $argv[1] ?? throw new InvalidArgumentException('Pass the path of Moodle config.php.');

require_once $CFG->dirroot . '/local/middaghelpdesk/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Middag\Demo\Helpdesk\Seed\\';

    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 3) . '/domain/Seed/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

Kernel::init();

$connection = HelpdeskModel::getConnectionResolver()?->connection()
    ?? throw new RuntimeException('The help desk kernel bound no connection.');
$seeded = HelpdeskSeeder::seed(HelpdeskRepositories::on($connection));

fwrite(STDOUT, sprintf("help-desk: %d ticket(s) seeded, %d failed\n", $seeded->successCount, $seeded->failureCount));

exit($seeded->isFullSuccess() ? 0 : 1);
