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

namespace Middag\Demo\Helpdesk\Command;

use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for {@see TransitionTicketCommand}. Applies the status change and stamps
 * resolved_at when entering a terminal state (resolved|closed), clearing it on
 * re-open. Fires `demo.ticket.transitioned` (the seam SLA escalation hooks into).
 */
#[AsMessageHandler]
final readonly class TransitionTicketCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private TicketRepository $tickets,
    ) {}

    public function __invoke(TransitionTicketCommand $command): int
    {
        $ticket = $this->tickets->get($command->id);
        $ticket->status = $command->toStatus;
        $ticket->resolvedAt = in_array($command->toStatus, ['resolved', 'closed'], true) ? time() : null;
        if ($this->tickets->store($ticket) === null) {
            throw TicketNotSavedException::refused('transition', $command->id);
        }

        $this->logger->info('TransitionTicketCommand handled', ['id' => $command->id, 'to' => $command->toStatus]);
        $this->hooks->doAction('demo.ticket.transitioned', $command->id, $command->toStatus);

        return $command->id;
    }
}
