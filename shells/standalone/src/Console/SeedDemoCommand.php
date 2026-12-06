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

use Middag\Demo\Helpdesk\Persistence\Repository\HelpdeskRepositories;
use Middag\Demo\Helpdesk\Seed\HelpdeskSeeder;
use Middag\Demo\Helpdesk\Shell\Standalone\Seed\UserSeeder;
use Middag\Framework\Database\Contract\ConnectionAdapterInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * `seed:demo` — runs the domain seeders and UserSeeder in the owned process.
 * It refuses to run when debug is off, and prints a generated password once.
 * Not shipped.
 */
#[AsCommand('seed:demo', 'Seed the help-desk sample data and the standalone logins')]
final class SeedDemoCommand extends Command
{
    public function __construct(
        private readonly ConnectionAdapterInterface $connection,
        private readonly UserSeeder $users,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->debug) {
            $output->writeln('<error>seed:demo runs only with debug on (APP_DEBUG=1).</error>');

            return Command::FAILURE;
        }

        foreach ($this->users->seed() as $email) {
            $output->writeln(sprintf('<info>login:</info> %s', $email));
        }

        if ($this->users->generatedPassword() !== null) {
            $output->writeln(sprintf('<info>password:</info> %s (generated; set DEMO_USER_PASSWORD to choose one)', $this->users->generatedPassword()));
        }

        $seeded = HelpdeskSeeder::seed(HelpdeskRepositories::on($this->connection));
        $output->writeln(sprintf(
            '<info>help-desk:</info> %d ticket(s) seeded with agents, customers, SLA and comments%s',
            $seeded->successCount,
            $seeded->isFullSuccess() ? '' : sprintf(' (%d failed)', $seeded->failureCount),
        ));

        return Command::SUCCESS;
    }
}
