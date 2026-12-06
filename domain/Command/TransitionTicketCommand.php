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

/**
 * Command: move a ticket along its status state machine
 * (new -> open -> pending -> resolved -> closed). Kept separate from
 * {@see UpdateTicketCommand} so the lifecycle transition is an explicit operation.
 */
final readonly class TransitionTicketCommand implements CommandInterface
{
    public function __construct(
        public int $id,
        public string $toStatus,
    ) {}

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return ['id' => $this->id, 'to_status' => $this->toStatus];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self(
            id: (int) ($payload['id'] ?? 0),
            toStatus: (string) ($payload['to_status'] ?? 'open'),
        );
    }
}
