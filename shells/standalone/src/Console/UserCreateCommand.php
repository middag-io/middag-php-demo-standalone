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

use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * `user:create` — creates one standalone login for an operator of an installed
 * app. The password is read from a hidden prompt, and every capability key
 * given must be the key of a definition in domain/Security.
 */
#[AsCommand('user:create', 'Create a standalone login')]
final class UserCreateCommand extends Command
{
    /** The capability keys the domain defines. */
    private const array KEYS = [AccessCapability::KEY, SuperviseCapability::KEY];

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED, 'The login email')
            ->addArgument('name', InputArgument::REQUIRED, 'The display name')
            ->addOption('capability', 'c', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'A domain capability key (repeat for more)', []);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = strtolower(trim((string) $input->getArgument('email')));

        /** @var list<string> $capabilities */
        $capabilities = array_values(array_unique(array_map(strval(...), (array) $input->getOption('capability'))));
        $unknown = array_diff($capabilities, self::KEYS);

        if ($unknown !== []) {
            $output->writeln(sprintf('<error>Unknown capability key(s): %s. Known: %s.</error>', implode(', ', $unknown), implode(', ', self::KEYS)));

            return Command::FAILURE;
        }

        if ($this->users->findByEmail($email) instanceof User) {
            $output->writeln(sprintf('<error>A login for %s already exists.</error>', $email));

            return Command::FAILURE;
        }

        $question = (new Question('Password: '))->setHidden(true)->setHiddenFallback(false);
        $helper = $this->getHelper('question');
        \assert($helper instanceof QuestionHelper);
        $password = (string) $helper->ask($input, $output, $question);

        if ($password === '' || \strlen($password) > PasswordHasherInterface::MAX_PASSWORD_LENGTH) {
            $output->writeln('<error>The password is empty or too long.</error>');

            return Command::FAILURE;
        }

        $this->users->save(new User(null, $email, (string) $input->getArgument('name'), $this->hasher->hash($password), $capabilities, time()));
        $output->writeln(sprintf('<info>login:</info> %s', $email));

        return Command::SUCCESS;
    }
}
