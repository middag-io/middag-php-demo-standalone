<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Console;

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
 * It refuses to run when debug is off and outside the test environment. Not
 * shipped.
 */
#[AsCommand('seed:demo', 'Seed the help-desk sample data and the standalone logins')]
final class SeedDemoCommand extends Command
{
    public function __construct(
        private readonly ConnectionAdapterInterface $connection,
        private readonly UserSeeder $users,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->debug && 'test' !== $this->environment && 'dev' !== $this->environment) {
            $output->writeln('<error>seed:demo runs only with debug on or in the dev and test environments.</error>');

            return Command::FAILURE;
        }

        foreach ($this->users->seed() as $email) {
            $output->writeln(sprintf('<info>login:</info> %s', $email));
        }

        $seeded = HelpdeskSeeder::seed($this->connection);
        $output->writeln(sprintf(
            '<info>help-desk:</info> %d ticket(s) seeded with agents, customers, SLA and comments%s',
            $seeded->successCount,
            $seeded->isFullSuccess() ? '' : sprintf(' (%d failed)', $seeded->failureCount),
        ));

        return Command::SUCCESS;
    }
}
