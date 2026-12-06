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
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `install:db` — creates the SQLite schema from the `#[Table]` descriptors and
 * records the version. It creates no login: `seed:demo` does, on a dev box.
 */
#[AsCommand('install:db', 'Create the SQLite schema and record its version')]
final class InstallCommand extends Command
{
    public function __construct(private readonly ConnectionAdapterInterface $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $runner = DemoMigrationRunner::forConnection($this->connection);
        $old = $runner->migrate();

        $output->writeln(sprintf('<info>tables:</info> %s', implode(', ', DemoMigrationRunner::schema()->tables())));
        $output->writeln(sprintf('<info>version:</info> %d -> %d', $old, DemoMigrationRunner::VERSION));

        return Command::SUCCESS;
    }
}
