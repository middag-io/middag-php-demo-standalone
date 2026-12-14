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

use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Middag\Demo\Helpdesk\Persistence\Repository\AgentRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TagRepository;
use Middag\Demo\Helpdesk\Persistence\Repository\TicketRepository;
use Middag\Framework\Kernel\Contract\HookManagerInterface;
use Middag\Framework\Shared\ValueObject\Uuid;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Handler for {@see CreateTicketCommand}. Persists through TicketRepository; new tickets start
 * in the `new` state (unassigned). Fires the `demo.ticket.created` action hook
 * (the SLA escalation and the webhook) and dispatches the TicketCreated domain
 * event (the listener that queues the mail). Returns the new id.
 */
#[AsMessageHandler]
final readonly class CreateTicketCommandHandler
{
    public function __construct(
        private LoggerInterface $logger,
        private HookManagerInterface $hooks,
        private EventDispatcherInterface $events,
        private TicketRepository $tickets,
        private TagRepository $tags,
        private AgentRepository $agents,
    ) {}

    public function __invoke(CreateTicketCommand $command): int
    {
        // Run the subject through the priority-ordered demo.ticket.subject filter
        // chain (TicketHooks) — the WordPress-style transform seam.
        $subject = (string) $this->hooks->applyFilters('demo.ticket.subject', $command->subject);

        $id = $this->tickets->store(new Ticket(
            id: null,
            subject: $subject,
            ref: (string) Uuid::v7(),
            body: $command->body,
            status: 'new',
            priority: $command->priority,
            channel: $command->channel,
            customerId: $command->customerId,
            agentId: $command->agentId,
            slaPolicyId: $command->slaPolicyId,
            tags: $command->tags,
            dueAt: $command->dueAt,
            createdAt: time(),
            userId: $command->userId,
            assigneeUserId: $this->agents->userIdOf($command->agentId),
        ));
        if ($id === null) {
            throw TicketNotSavedException::refused('create');
        }

        $this->tags->syncTicket($id, $command->tags);
        $this->logger->info('CreateTicketCommand handled', ['id' => $id]);
        $this->hooks->doAction('demo.ticket.created', $id, $command->priority);
        $this->events->dispatch(new TicketCreated($id, $command->priority));

        return $id;
    }
}
