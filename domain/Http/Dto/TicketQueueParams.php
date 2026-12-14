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

namespace Middag\Demo\Helpdesk\Http\Dto;

/**
 * The query string of the ticket queue, mapped by #[MapQueryString] on
 * TicketController::index: the queue table keeps its state under its block
 * key, `tickets[...]` (UI-004), so the one property is that array as sent.
 * TicketQueueQuery type-checks and clamps every value in it, so a crafted URL
 * falls back to the defaults instead of failing the page. A block key that is
 * not a map (`?tickets=x`) cannot be mapped at all: TicketController answers
 * it with 400, as the agent roster answers `?agents=x`.
 */
final readonly class TicketQueueParams
{
    /**
     * @param null|array<mixed> $tickets the parameters under the `tickets` block key
     */
    public function __construct(
        public ?array $tickets = null,
    ) {}

    /**
     * @return array<mixed>
     */
    public function state(): array
    {
        return $this->tickets ?? [];
    }
}
