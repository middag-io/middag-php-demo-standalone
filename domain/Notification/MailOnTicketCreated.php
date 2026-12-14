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

namespace Middag\Demo\Helpdesk\Notification;

use Middag\Demo\Helpdesk\Command\MailNewTicketCommand;
use Middag\Demo\Helpdesk\Event\TicketCreated;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Listens for the TicketCreated domain event and sends MailNewTicketCommand to
 * the `async` transport: the request that creates the ticket records the
 * ticket and the message, and the worker writes the summary and mails the
 * help desk (MailNewTicketCommandHandler), so a failing mail transport never
 * fails the ticket creation. Registered by #[AsEventListener]; the event type
 * of __invoke() names the event.
 */
#[AsEventListener]
final readonly class MailOnTicketCreated
{
    public function __construct(private MessageBusInterface $bus) {}

    public function __invoke(TicketCreated $event): void
    {
        $this->bus->dispatch(new MailNewTicketCommand($event->ticketId));
    }
}
