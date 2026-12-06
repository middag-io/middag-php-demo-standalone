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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Command;

use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * Health probe for the async worker: a ping sent through a transport and handled
 * by WorkerPingCommandHandler on the other side.
 */
final readonly class WorkerPingCommand implements CommandInterface
{
    public function __construct(public string $token) {}

    /** @return array{token: string} */
    public function toPayload(): array
    {
        return ['token' => $this->token];
    }

    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload): static
    {
        return new self((string) ($payload['token'] ?? ''));
    }
}
