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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Command;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handles WorkerPingCommand: remembers the tokens it saw. Registered
 * through #[AsMessageHandler]; the __invoke() type names the command.
 */
#[AsMessageHandler]
final class WorkerPingCommandHandler
{
    /** @var list<string> */
    private array $seen = [];

    public function __invoke(WorkerPingCommand $command): string
    {
        $this->seen[] = $command->token;

        return 'pong:' . $command->token;
    }

    /**
     * @return list<string>
     */
    public function seen(): array
    {
        return $this->seen;
    }
}
