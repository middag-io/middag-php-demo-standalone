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

namespace Middag\Demo\Helpdesk\Tests\Support\Container;

use Middag\Framework\Bus\Contract\CommandInterface;
use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Test-only asynchronous message whose handler always fails without retry.
 */
#[AsMessage(transport: 'async')]
final readonly class FailingProbeCommand implements CommandInterface
{
    public function __construct(public string $reason = 'probe') {}

    public function toPayload(): array
    {
        return ['reason' => $this->reason];
    }

    public static function fromPayload(array $payload): static
    {
        return new self((string) ($payload['reason'] ?? 'probe'));
    }
}
