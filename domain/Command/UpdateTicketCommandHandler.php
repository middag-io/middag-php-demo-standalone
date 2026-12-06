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

use Middag\Demo\Helpdesk\Persistence\Model\Tag;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Handler for {@see UpdateTicketCommand}. findOrFail loads the row, attribute
 * writes mark it dirty, save() routes to performUpdate(). Fires
 * `demo.ticket.updated`. Status changes go through {@see TransitionTicketCommand}.
 */
#[AsMessageHandler]
final readonly class UpdateTicketCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
    ) {}

    public function __invoke(UpdateTicketCommand $command): int
    {
        $ticket = Ticket::findOrFail($command->id);
        $ticket->subject = $command->subject;
        $ticket->body = $command->body;
        $ticket->priority = $command->priority;
        $ticket->channel = $command->channel;
        $ticket->agent_id = $command->agentId;
        $ticket->sla_policy_id = $command->slaPolicyId;
        $ticket->tags = $command->tags;
        $ticket->satisfaction = $command->satisfaction;
        if (!$ticket->save()) {
            throw TicketNotSavedException::refused('update', $command->id);
        }

        Tag::syncTicket($command->id, $ticket->tags);

        $this->logger->info('UpdateTicketCommand handled', ['id' => $command->id]);
        $this->hooks->doAction('demo.ticket.updated', $command->id);

        return $command->id;
    }
}
