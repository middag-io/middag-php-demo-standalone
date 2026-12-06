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

namespace Middag\Demo\Helpdesk\Schedule;

use Middag\Demo\Helpdesk\Command\EscalateSlaCommand;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Dispatches EscalateSlaCommand for each open high or urgent ticket whose due
 * time has passed and that was not escalated for the breach yet, and returns
 * how many it dispatched. The escalation handler marks the ticket
 * (`sla_breached_at`), so a later sweep skips it. The mark of the escalation on
 * creation (`escalated_at`) is a different one: a ticket escalated when it was
 * created is still escalated once when its SLA breaches.
 */
#[AsMessageHandler]
final readonly class SweepSlaCommandHandler
{
    public function __construct(
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(SweepSlaCommand $command): int
    {
        $breached = Ticket::query()
            ->whereIn('priority', ['high', 'urgent'])
            ->whereNotIn('status', ['resolved', 'closed'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', time())
            ->whereNull('sla_breached_at')
            ->get();

        foreach ($breached as $ticket) {
            $this->bus->dispatch(new EscalateSlaCommand((int) $ticket->id, (string) $ticket->priority, EscalateSlaCommand::REASON_BREACH));
        }

        $this->logger->info('SLA sweep ran', ['breached' => $breached->count()]);

        return $breached->count();
    }
}
