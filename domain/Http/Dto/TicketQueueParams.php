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
 * The raw query string of the ticket queue, mapped by #[MapQueryString] on
 * TicketController::index (`per_page` maps onto $perPage). Every value stays a
 * string as sent: TicketQueueQuery validates and clamps it, so a crafted URL
 * falls back to the defaults instead of failing the page.
 */
final readonly class TicketQueueParams
{
    /**
     * @param null|array<string, mixed> $filter `filter[<key>]`, comma-separated values
     */
    public function __construct(
        public ?string $page = null,
        public ?string $perPage = null,
        public ?string $sort = null,
        public ?string $direction = null,
        public ?string $search = null,
        public ?array $filter = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        return array_filter([
            'page' => $this->page,
            'per_page' => $this->perPage,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'search' => $this->search,
            'filter' => $this->filter,
        ], static fn (mixed $value): bool => null !== $value);
    }
}
