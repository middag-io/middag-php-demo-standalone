<?php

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
 */
#[AsMessage(transport: 'async')]
final readonly class EscalateSlaCommand implements CommandInterface
{
    public function __construct(
        public int $ticketId,
        public string $priority,
    ) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return ['ticketId' => $this->ticketId, 'priority' => $this->priority];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self((int) ($payload['ticketId'] ?? 0), (string) ($payload['priority'] ?? 'normal'));
    }
}
