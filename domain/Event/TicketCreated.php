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

namespace Middag\Demo\Helpdesk\Event;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Domain event: a ticket was created. CreateTicketCommandHandler dispatches it
 * through the composition's Symfony event dispatcher (the event name is the
 * class); #[AsEventListener] services react to it. String hooks such as
 * `demo.ticket.created` stay on the hook manager.
 */
#[Exclude]
final readonly class TicketCreated
{
    public function __construct(
        public int $ticketId,
        public string $priority,
    ) {}
}
