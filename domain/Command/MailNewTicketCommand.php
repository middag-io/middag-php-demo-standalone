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
 * Async command: mail the help desk about a created ticket, with its summary
 * attached.
 *
 * Sent by MailOnTicketCreated when the TicketCreated event fires. `#[AsMessage]`
 * routes it to the `async` transport, as EscalateSlaCommand, so the request
 * that creates the ticket only records the ticket and this message: the
 * summary write and the mail run in the worker, and a mail transport that
 * fails there goes through the retry strategy and the failure transport
 * instead of failing the ticket creation. The payload is the ticket id only.
 */
#[AsMessage(transport: 'async')]
final readonly class MailNewTicketCommand implements CommandInterface
{
    public function __construct(public int $ticketId) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return ['ticketId' => $this->ticketId];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self((int) ($payload['ticketId'] ?? 0));
    }
}
