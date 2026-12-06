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

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * `debug:request` — replays one JSON request through the composition's HTTP
 * kernel and prints the status and body. Registered only in `dev`.
 */
#[When('dev')]
#[AsCommand('debug:request', 'Run one request through the HTTP kernel')]
final class DebugRequestCommand extends Command
{
    public function __construct(
        #[Autowire(service: 'http_kernel')]
        private readonly HttpKernelInterface $kernel,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('path', InputArgument::OPTIONAL, 'Request path', '/')
            ->addArgument('method', InputArgument::OPTIONAL, 'HTTP method', 'GET');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $request = Request::create((string) $input->getArgument('path'), (string) $input->getArgument('method'));
        $request->headers->set('Accept', 'application/json');

        $response = $this->kernel->handle($request);

        $output->writeln('STATUS: ' . $response->getStatusCode());
        $output->writeln((string) $response->getContent());

        return $response->isSuccessful() ? Command::SUCCESS : Command::FAILURE;
    }
}
