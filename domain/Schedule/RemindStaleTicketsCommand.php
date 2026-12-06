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

use Middag\Framework\Bus\Attribute\RecurringCommand;
use Middag\Framework\Bus\Contract\CommandInterface;

/**
 * Once a day, at a fixed frequency rather than a cron expression: remind the
 * help desk of the tickets left `pending` for longer than
 * RemindStaleTicketsCommandHandler::STALE_AFTER.
 */
#[RecurringCommand(every: '1 day')]
final readonly class RemindStaleTicketsCommand implements CommandInterface
{
    public function toPayload(): array
    {
        return [];
    }

    public static function fromPayload(array $payload): static
    {
        return new self();
    }
}
