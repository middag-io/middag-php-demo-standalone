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

use Middag\Framework\Bus\Contract\CommandInterface;
use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Async command: escalate a ticket whose priority breaches its SLA.
 *
 * Enqueued (not handled inline) by the `demo.ticket.created` action of
 * TicketHooks for a high or urgent ticket, and by the SLA sweep: `#[AsMessage]`
 * routes it to the `async` transport, and the worker (`messenger:consume
 * async`) handles it off the request's critical path.
 *
 * The reason tells the two apart: `created` (the hook, on creation) and
 * `breach` (the sweep, once the due time has passed). Each reason has its own
 * mark on the ticket, so one escalation never hides the other.
 */
#[AsMessage(transport: 'async')]
final readonly class EscalateSlaCommand implements CommandInterface
{
    public const string REASON_CREATED = 'created';

    public const string REASON_BREACH = 'breach';

    public function __construct(
        public int $ticketId,
        public string $priority,
        public string $reason = self::REASON_CREATED,
    ) {}

    /**
     * The ticket column that marks the escalation for this reason.
     */
    public function markColumn(): string
    {
        return self::REASON_BREACH === $this->reason ? 'sla_breached_at' : 'escalated_at';
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return ['ticketId' => $this->ticketId, 'priority' => $this->priority, 'reason' => $this->reason];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self((int) ($payload['ticketId'] ?? 0), (string) ($payload['priority'] ?? 'normal'), (string) ($payload['reason'] ?? self::REASON_CREATED));
    }
}
