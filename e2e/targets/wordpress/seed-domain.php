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
 * Test-only seed of the E2E target contract (DEMO-004) on WordPress: the help
 * desk's sample data (agents, customers, SLA policies, tickets) through the
 * domain seeder, on the connection the plugin's kernel binds. The seeder lives
 * in domain/Seed/, which no artifact ships, so this script loads it from the
 * working tree. It lives under e2e/ and never ships in an artifact. The users
 * come from shells/wordpress/dev/seed-users.php.
 *
 * Usage: wp eval-file e2e/targets/wordpress/seed-domain.php (the plugin active)
 */

use Middag\Demo\Helpdesk\Persistence\Model\HelpdeskModel;
use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;

spl_autoload_register(static function (string $class): void {
    $prefix = 'Middag\Demo\Helpdesk\Seed\\';

    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 3) . '/domain/Seed/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

$connection = HelpdeskModel::getConnectionResolver()?->connection()
    ?? throw new RuntimeException('The help desk kernel bound no connection: is the plugin active and booted?');
$seeded = HelpdeskSeeder::seed(HelpdeskRepositories::on($connection));

fwrite(STDOUT, sprintf("help-desk: %d ticket(s) seeded, %d failed\n", $seeded->successCount, $seeded->failureCount));

exit($seeded->isFullSuccess() ? 0 : 1);
