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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Console;

use Middag\Demo\Helpdesk\Shell\Standalone\Schema\DemoMigrationRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `migrate:discover` — lists the `#[Table]` descriptors the SQLite migration
 * runner would apply.
 */
#[AsCommand('migrate:discover', 'List the #[Table] descriptors the SQLite migration runner applies')]
final class MigrateDiscoverCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $schema = DemoMigrationRunner::schema();

        foreach (DemoMigrationRunner::TABLES as $class) {
            $output->writeln(sprintf('  %s', $class));
        }

        $output->writeln(sprintf('<info>%d descriptor(s): %s</info>', \count(DemoMigrationRunner::TABLES), implode(', ', $schema->tables())));

        return Command::SUCCESS;
    }
}
