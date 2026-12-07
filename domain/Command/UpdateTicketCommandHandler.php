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

use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TagRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for {@see UpdateTicketCommand}. TicketRepository loads the ticket and
 * writes it back through the model, whose saving guard validates it. Fires
 * `demo.ticket.updated`. Status changes go through {@see TransitionTicketCommand}.
 */
#[AsMessageHandler]
final readonly class UpdateTicketCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private TicketRepository $tickets,
        private TagRepository $tags,
        private AgentRepository $agents,
    ) {}

    public function __invoke(UpdateTicketCommand $command): int
    {
        $ticket = $this->tickets->get($command->id);
        $ticket->subject = $command->subject;
        $ticket->body = $command->body;
        $ticket->priority = $command->priority;
        $ticket->channel = $command->channel;
        if ($ticket->agentId !== $command->agentId) {
            // The responsible user is the one of the agent at assignment time;
            // a later change of the agent's user leaves the ticket as it was.
            $ticket->assigneeUserId = $this->agents->userIdOf($command->agentId);
        }
        $ticket->agentId = $command->agentId;
        $ticket->slaPolicyId = $command->slaPolicyId;
        $ticket->tags = $command->tags;
        $ticket->satisfaction = $command->satisfaction;
        if ($this->tickets->store($ticket) === null) {
            throw TicketNotSavedException::refused('update', $command->id);
        }

        $this->tags->syncTicket($command->id, $ticket->tags);

        $this->logger->info('UpdateTicketCommand handled', ['id' => $command->id]);
        $this->hooks->doAction('demo.ticket.updated', $command->id);

        return $command->id;
    }
}
